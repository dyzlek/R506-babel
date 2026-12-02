# Annuaire, testeur et évaluation R5.06

Résumé des pages de Moodle et de la documentation de l'annuaire, reçues le 1er décembre 2026. Le contrat d'API est à côté : [`openapi.yaml`](openapi.yaml) (v1.1.0). Ce qu'il nous reste à aligner : [fiche 27](../fonctionnalites/27-contrat-api-commun.md).

## L'annuaire

- Site : https://mrll.fr/babel (adresse complète : `https://web-mmi2.iutbeziers.fr/~damien.marill/babel`), connexion avec le compte Moodle.
- C'est un carnet d'adresses : aucune page ni recherche ne passe par lui.
- **Chaque étudiant a sa bibliothèque**, donc son identifiant, sa clé de moteur et sa note. L'identifiant `babel-3` de notre `.env.example` est à remplacer.

| Secret | À quoi il sert |
|---|---|
| **secret d'annonce** | prouve à l'annuaire que c'est bien ta bibliothèque. **Affiché une seule fois.** Il ne circule jamais entre bibliothèques |
| **jeton réseau** | le même pour les 10 bibliothèques, ouvre seulement `GET /textes-bannis` chez les pairs |

Les deux vont dans le `.env`, jamais dans git. Dans `.env.example`, les noms sans valeur :

```dotenv
BABEL_ANNUAIRE=https://web-mmi2.iutbeziers.fr/~damien.marill/babel
BABEL_SECRET_ANNONCE=
BABEL_JETON_RESEAU=
```

### `POST /api/v1/annonce`, au démarrage puis toutes les 5 minutes

En-tête `Authorization: Bearer <secret d'annonce>`, corps `{"url": "https://…"}` : l'URL publique, sans `/api/v1` ni barre finale. L'annuaire appelle `{url}/api/v1/identite` (4 secondes au plus) et vérifie l'identifiant.

Réponse 200 : `bibliotheque`, `pairs`, `annonce_suivante_s` (300) et `avertissements` (ce qui ne respecte pas le contrat dans notre `/identite` ; l'annonce réussit quand même).

- `pairs` : les autres bibliothèques dont l'URL a été vérifiée, en ligne ou non. `en_ligne` est vrai si le pair s'est annoncé depuis moins de 15 minutes : **n'interroger que ceux-là** (V15).
- Garder `empreinte_cle` de chaque pair pour repérer un changement de clé (A9).

| Statut | Code | Quand |
|---|---|---|
| 401 | `ERR_INVALID_ANNOUNCE_SECRET` | secret absent ou faux |
| 422 | `ERR_INVALID_PARAMETER` | `url` absente, mal écrite ou adresse privée (donc pas `localhost`) |
| 409 | `ERR_ALREADY_EXISTS` | URL déjà prise par une autre bibliothèque |
| 502 | `ERR_PEER_UNREACHABLE` | notre `/api/v1/identite` ne répond pas en 200 avec du JSON |
| 422 | `ERR_IDENTITY_MISMATCH` | l'identifiant renvoyé n'est pas le nôtre |
| 429 | `ERR_TOO_MANY_REQUESTS` | plus de 12 annonces en une minute (`Retry-After`) |

### `GET /api/v1/pairs`

Même en-tête, sans corps : relit `{"pairs": […]}` sans rien vérifier. 30 appels par minute au plus.

### À ne pas recopier tel quel

L'exemple Laravel de la documentation appelle `env()` dans `routes/console.php`. Son commentaire le dit lui-même : passer par `config/`. Après `php artisan config:cache`, `env()` renvoie `null` et l'annonce partirait sans secret. Chez nous : une entrée dans `config/bibliotheque.php`, lue avec `config()`.

## Le testeur de conformité

- 62 vérifications : 30 sur la porte réseau, 32 sur la porte application (stories Indispensable). Adresses, phrases et comptes sont tirés au sort à chaque passage.
- Se lance depuis la page de sa bibliothèque, un passage par minute, sur l'URL vérifiée par l'annonce. Il faut donc un serveur joignable depuis internet (ngrok, par exemple).
- Il envoie `ngrok-skip-browser-warning: 1` et ne fait aucun appel en parallèle : `php artisan serve` suffit. Un 429 n'est pas un échec, il attend.
- Il crée un compte `testeur.…@example.org`, le supprime avec `DELETE /app/moi`, et laisse un lien court et deux signalements.
- Il lui faut **au moins une collection publique** (le seeder en crée une).
- Son résultat est une estimation. La note officielle est calculée par le même testeur sur le commit du tag `r506`.

### Avant d'ouvrir son serveur avec ngrok

L'URL est publique, donc n'importe qui peut l'ouvrir :

- `APP_DEBUG=false` : sinon, une erreur 500 montre du code et de la configuration ;
- **changer le mot de passe du compte `admin@example.com`** : le seeder lui donne `password`, et `/admin` est accessible par la même URL ;
- `APP_URL` = l'URL ngrok. Avec ngrok gratuit, elle change à chaque redémarrage, et l'annonce suivante la met à jour.

## L'évaluation : deux notes individuelles sur 20

**Code : 60 %.** Le commit du tag `r506` sur `main`, poussé **au plus tard le jeudi 3 décembre à 23 h 59**. **Oral : 40 %.** Vendredi 4 décembre, entre 9 h 35 et 10 h 55, salle D111, 8 minutes, sans diaporama.

À faire avant jeudi 23 h 59 :

- [ ] ajouter **DamienMarill** comme collaborateur du dépôt GitHub (consigne retirée ensuite par l'enseignant : déposer le dépôt sur Moodle suffit)
- [ ] passer le testeur sur mrll.fr/babel et corriger jusqu'au vert
- [ ] `git tag r506` puis `git push origin r506`, sur le bon commit
- [ ] rendre le dépôt dans « Rendu du code » sur Moodle, **après** avoir poussé le tag
- [ ] réserver son créneau d'oral

| Note de code | Points |
|---|---|
| Conformité au contrat d'API | 5 |
| Données et Eloquent | 3 |
| Architecture Laravel | 3 |
| Sécurité et autorisation | 3 |
| Back-office Filament | 2 |
| Tests et CI | 2 |
| Réseau et temps réel | 1 |
| Qualité et Git | 1 |
| Bonus (stories Bonus) | jusqu'à +1 |

Le dépôt doit s'installer avec `composer install`, `php artisan migrate:fresh --seed` et `php artisan test`, avec un `.env.example` et un README. Une fonctionnalité présente mais non appliquée (une authentification qui ne protège aucune route, par exemple) ne rapporte qu'une petite partie des points.

| Oral | Points |
|---|---|
| Expliquer une partie de son propre code, choisie par l'enseignant | 6 |
| Trois questions tirées au sort | 12 |
| Précision du vocabulaire | 2 |

Venir avec son ordinateur et le dépôt ouvert au tag `r506`. Thèmes : HTTP, REST et contrat ; Laravel et données ; authentification et sécurité ; moteur et architecture Babel ; tests, CI et temps réel. « Je ne sais pas » vaut mieux qu'une réponse inventée. L'IA est autorisée pour coder : l'oral vérifie que l'on comprend ce qu'on rend.
