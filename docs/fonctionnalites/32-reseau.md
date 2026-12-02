# 32 · Le réseau : annuaire, client réseau, recherche réseau (issues #31 à #34, #36)

## Ce qui est fait (2 décembre)

| Quoi | Où | Story |
|---|---|---|
| S'annoncer à l'annuaire et ranger les pairs | `App\Reseau\Annuaire`, commande `reseau:annoncer` | #31 |
| Contrôler chaque pair toutes les 5 minutes | `App\Reseau\ControlePairs`, commande `reseau:controler` | A9, #32 |
| Appeler un pair : 2 s, vérification contre le contrat, échecs | `App\Reseau\ClientPair`, `SchemasDuContrat` | #34 |
| Lire des pages ici ou ailleurs, 50 par appel | `App\Reseau\LecteurPages` | B1 |
| `POST /lectures` | `LecturesController` | B1 |
| `GET /app/infos` | `InfosController` | V19, V20, A8 |
| `GET /app/bibliotheques`, leurs collections et pages populaires | `BibliothequeController` | V13, V21, A9 |
| Lire la page d'un pair | `LirePageController` | V16, M13 |
| Recherche réseau, une tâche par pair, état en cache | `App\Reseau\RechercheReseau`, `InterrogerPair`, événements | V15, #33 |
| Convertir les adresses importées, `GET /app/moi/import` | `ConvertirAdressesImportees` | M12 |
| Textes bannis dans les pages des pairs, passage d'un lien court chez un pair | `Moderation`, `LienCourtController` | #35, V11 |
| Relever les textes bannis des pairs (toutes les 15 min) | `App\Reseau\ReleveTextesBannis`, `reseau:relever-textes-bannis` | A7, B5, #35 |

Les **55 routes du contrat** sont écrites (`A_VENIR` est vide dans `ContratTest`). 531 tests verts, PHPStan sans erreur. Essai en HTTP sur un vrai serveur : il a trouvé un bug que les tests ne voyaient pas (voir « Cache » plus bas).

## Pour le lancer

```bash
php artisan queue:work        # les tâches : un pair par tâche, la conversion des imports
php artisan schedule:work     # toutes les 5 minutes : annonce et contrôle des pairs
php artisan reseau:annoncer   # s'annoncer tout de suite au démarrage
php artisan reverb:start      # le temps réel (port 8080)
```

Dans le `.env` : `APP_URL` = l'URL publique (ngrok), `BABEL_SECRET_ANNONCE` (affiché une fois par l'annuaire), `BABEL_JETON_RESEAU`. Le secret ne circule jamais entre pairs, et la commande ne l'affiche jamais, même quand l'annonce échoue.

## Les choix, et pourquoi

### Un seul endroit appelle les pairs : `ClientPair`

Les règles du contrat sont appliquées **une fois**, au même endroit :

- **2 secondes** au plus, connexion comprise (`timeout` et `connectTimeout`) ;
- **la réponse est comparée au contrat** avant qu'on s'en serve. Un pair peut être mal codé, ou ne pas être une bibliothèque du tout. Hors contrat = échec, comme un pair éteint (schéma `ResultatPair` : « éteint, trop lent ou hors contrat ») ;
- **hors ligne au 3e échec de suite**, et un succès remet le compteur à zéro (livrable 4, choix 8) ;
- **un 429 n'est pas un échec** : le pair est en ligne mais occupé. Chez nous, 503 `ERR_PEER_BUSY` avec son `Retry-After` ;
- **un pair hors ligne n'est plus appelé** : réponse immédiate, au lieu de 2 secondes d'attente à chaque fois. Seul le contrôle régulier le rappelle, et le remet en ligne s'il répond ;
- pas de redirection suivie, et l'en-tête `ngrok-skip-browser-warning` (sinon ngrok gratuit renvoie une page HTML).

**Sécurité (SSRF).** L'URL d'un pair vient de l'annuaire, qui refuse les adresses privées. Elle ne vient jamais d'une requête : personne ne peut faire appeler par notre serveur l'adresse de son choix. Pour la même raison, l'`id` d'une collection n'est transmis au pair que s'il a la forme du contrat (`[A-Za-z0-9_-]{1,64}`). Un `../pages-populaires` ne passe pas.

### Vérifier contre le contrat, avec le fichier de l'enseignant

`SchemasDuContrat` utilise le même validateur JSON Schema que les tests (`opis/json-schema`, passé en dépendance de production) sur `docs/contrat/openapi.yaml`. On ne recopie pas les règles du contrat dans le code : si le contrat change, la vérification change avec lui. Lire le YAML prend 40 ms. Les schémas sont donc gardés en cache, en JSON (1 ms à relire), et relus si le fichier change.

### L'annuaire et le contrôle : deux tâches, toutes les 5 minutes

- **L'annonce** donne la liste des pairs : URL, nom, empreinte de clé, date de leur dernière annonce. Cette date est rangée dans `vue_annuaire_le`. Un pair est « en ligne pour l'annuaire » s'il s'est annoncé il y a moins de 15 minutes. On garde la date plutôt qu'un booléen, et on refait le calcul au moment de s'en servir.
- **Le contrôle** appelle `GET /identite` chez chaque pair, **en parallèle** (`Http::pool`) : 2 secondes au plus en tout, au lieu de 2 secondes par pair. C'est lui qui tient l'état affiché par `GET /app/bibliotheques` et `/admin/reseau`. Une page de l'application web ne déclenche donc jamais d'appel réseau.
- **Clé changée (A9)** : si l'empreinte publiée change, on date `cle_changee_le`. Les adresses enregistrées vers ce pair ne désignent plus les mêmes textes.
- **Nouvelle URL** (ngrok redémarré) : l'état et les échecs repartent de zéro. Ils concernaient l'ancienne adresse.

### La recherche réseau (V15)

1. `POST /app/recherches-reseau` cherche ici, **normalise une fois** et envoie le texte normalisé aux pairs.
2. Elle dépose **une tâche par pair** (`InterrogerPair`) et répond **202** tout de suite. La requête de l'application web n'attend pas les pairs.
3. Chaque tâche range son résultat et publie l'événement `resultat`. La dernière publie `terminee`.

Les choix :

- **Qui est interrogé** : en ligne pour l'annuaire **et** pas hors ligne pour nous. Un pair « inconnu » (jamais contrôlé) est interrogé : c'est le seul moyen de savoir s'il répond. Les autres vont dans `absents`.
- **L'état vit dans le cache, pas en base** : le contrat le demande (« au moins 10 minutes »), et il disparaît tout seul. On le garde 15 minutes.
- **Un verrou** (`Cache::lock`) : deux tâches qui finissent en même temps ne doivent pas s'écraser (lire, ajouter, écrire).
- **Qui termine** : la tâche qui apporte le dernier résultat. Il n'y a pas besoin de `Bus::batch` ni de table de lots. Une tâche qui plante compte comme `sans_reponse` (`failed()`), sinon la recherche ne finirait jamais.
- **Une seule tentative** par tâche : rejouer une recherche 2 minutes plus tard n'aurait plus de sens pour la personne qui attend.
- **Identifiant déjà pris : 409**. `Cache::add` (et pas `put`) fait gagner une seule demande si deux arrivent ensemble.
- **Parallélisme** : avec un seul `queue:work`, les pairs sont interrogés l'un après l'autre (2 s au plus chacun). Avec plusieurs, en même temps. Question d'oral possible : pourquoi pas `Http::pool` dans une seule tâche ? Ce serait plus rapide avec un seul worker, mais le contrat et le livrable 4 parlent d'une tâche par pair, qui publie dès qu'elle a fini.
- **Temps réel** : voir la section suivante.

### Le temps réel : Reverb

Installé avec `php artisan install:broadcasting --reverb --without-node` (sans la partie JavaScript : Echo ira dans l'application Angular). Le serveur se lance avec `php artisan reverb:start`.

- **Les événements** : `ShouldBroadcastNow`, canal public `recherche-reseau.{identifiant}`, `broadcastAs` `resultat` et `terminee` (contrat). *Now* : publiés tout de suite depuis la tâche du pair, sans repasser par la file.
- **Canal public, aucune règle à écrire dans `routes/channels.php`** : l'identifiant est un UUID v4 tiré par l'application web, impossible à deviner, et la recherche n'a rien de privé. Un canal privé demanderait une authentification du WebSocket pour rien.
- **`temps_reel` dans `GET /app/infos`** : lu dans `config/broadcasting.php`, la configuration que Laravel utilise pour publier. L'application web se branche donc forcément au même serveur. Seule la **clé publique** (`REVERB_APP_KEY`) part ; le **secret** (`REVERB_APP_SECRET`) signe les publications et ne sort jamais du serveur (un test le vérifie). `null` si `BROADCAST_CONNECTION` n'est pas `reverb` (les tests, ou un serveur sans Reverb).
- **Le temps réel est un plus, pas une condition** : l'état est d'abord rangé dans le cache, puis publié. Si Reverb est arrêté, la publication échoue : `rescue()` note l'erreur dans le journal au lieu de faire échouer la tâche, et l'application web peut toujours relire `GET /app/recherches-reseau/{identifiant}`. Sans ça, Reverb arrêté = recherche réseau en panne. Un test le vérifie avec un Reverb injoignable.
- **Essai réel (2 déc.)** : un petit client WebSocket (protocole Pusher) abonné au canal a reçu `resultat` pour `floryen-duflot05` (trouvé), `resultat` pour `maxens-babel` (sans réponse), puis `terminee`.
- **Hôte** : `localhost:8080`. Le WebSocket n'est pas passé par ngrok (un seul tunnel gratuit, sur le port 8000) : c'est l'application web qui s'y branche, et elle tourne sur la même machine. En production, il faudrait un hôte public et `wss://` (`REVERB_SCHEME=https`).

### Le cache : le bug trouvé en HTTP réel

En test, le cache est en mémoire (`CACHE_STORE=array`) : tout passait. Sur un vrai serveur, le cache est en base. Laravel 13 refuse par défaut de relire un objet PHP sérialisé dans le cache (`serializable_classes => false`), pour empêcher une « gadget chain » si `APP_KEY` fuit. La recherche était lancée (202), puis introuvable (404).

Correctif : **autoriser une seule classe**, `EtatRechercheReseau`. Elle est finale et n'a ni `__wakeup` ni `__destruct`, donc rien d'exploitable. La protection reste en place pour toutes les autres classes. Un test passe désormais par le cache en base. Il échoue sans le correctif (vérifié).

### Ce qu'on montre d'un pair (V21) : filtré par NOS textes bannis

Une collection ou des pages populaires d'un pair : ses pages sont lues là où elles sont (`POST /lectures`, 50 par appel), et on retire celles qui contiennent un de **nos** textes bannis appliqués. Chaque bibliothèque décide pour elle.

- **Sans texte banni appliqué, rien n'est lu** : c'est le cas le plus fréquent, et ça évite de vider le quota du pair.
- **Une page qu'on n'a pas pu lire n'est pas montrée** : on ne montre que ce qu'on a vérifié. `nombre_pages` compte les pages montrées (contrat).
- Rien n'est enregistré chez nous.

### `POST /lectures` : toujours 200

Chaque adresse est jugée à part par F5 : une adresse refusée reçoit ses erreurs à sa place, dans l'ordre. Seule la forme de la liste peut donner 422 (vide, plus de 50 éléments, autre chose que du texte).

### La conversion des imports (M12)

Une adresse ne veut rien dire sans sa clé. Pour la convertir, on lit la page chez son origine (`POST /lectures`), puis on retrouve **le même texte ici** avec `chercher(texte, 'page')`. C'est la propriété du moteur : `chercher(lire($a), 'page')` donne l'adresse qui porte exactement ce texte.

- La tâche est lancée après l'import, puis **toutes les 10 minutes** : une origine éteinte est réessayée plus tard.
- Elle est unique (`ShouldBeUnique`).
- Un marque-page déjà présent chez nous est **fusionné** (règle 20).
- `GET /app/moi/import` donne ce qui reste à convertir et la date de la dernière tentative.

### Passage d'un lien court vers la page d'un pair

Le passage est maintenant vérifié dans la page lue chez le pair. Si le pair ne répond pas, le lien est créé **sans vérification** du passage. Le contrat ne prévoit pas de 502 sur cette route, et refuser le lien parce qu'un autre serveur est éteint punirait la personne pour rien.

## Tests

`tests/Feature/Api/ReseauTest.php` (36 tests, dont 2 pour Reverb) et `tests/Feature/AnnuaireTest.php` (7 tests). Les pairs et l'annuaire sont simulés avec `Http::fake()`.

`TestCase` appelle maintenant `Http::preventStrayRequests()` : un appel non simulé fait échouer le test. Avant, un ancien test appelait vraiment `https://babel-N.example.org`.

## Reste à faire

- ~~S'annoncer pour de vrai, le testeur~~ : fait le 2 décembre (62/62).
- `ReverifierPublications` (chaque nuit) ne relit encore que nos pages publiées. Une page d'un pair est vérifiée au moment de publier, pas la nuit.
