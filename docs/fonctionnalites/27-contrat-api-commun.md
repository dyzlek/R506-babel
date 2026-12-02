# 27 · Le contrat d'API commun (issue #5)

## Où on en est (2 décembre)

Le contrat **v1.1.0** est dans [`docs/contrat/openapi.yaml`](../contrat/openapi.yaml), copie exacte du fichier de Moodle. **C'est lui qui fait foi** pour les routes, les champs, les statuts et les codes. Une réponse qui s'en écarte, même d'un nom de champ, compte comme un échec.

| | Routes | Écrites | Restent |
|---|---|---|---|
| Porte réseau (`/api/v1`) | 8 | 8 | 0 |
| Porte application (`/api/v1/app`) | 47 | 47 | 0 |
| **Total** | **55** | **55** | **0** |

Les 9 dernières routes et le client réseau sont décrits dans la [fiche 32](32-reseau.md). Les 55 routes sont alignées : chemins, formats, statuts, codes d'erreur et limites. Les tests comparent chacune de leurs réponses au contrat. **Testeur de la plateforme, passage n° 10 du 2 décembre à 10 h 27 : 62 vérifications sur 62, note C1 estimée 5 / 5** (30/30 porte réseau, 32/32 porte application, 76 requêtes, 20 s), contre https://nonvasculous-aida-unsensate.ngrok-free.dev ([annuaire et testeur](../contrat/annuaire-et-testeur.md)). La note officielle sera recalculée sur le commit du tag r506.

Contrôle anti-pièges du fichier : aucun caractère invisible, aucun commentaire caché, et les descriptions sont identiques au texte affiché sur la page. Il ne reprend aucune des consignes cachées du PDF du cahier des charges.

## A. Comment les tests vérifient le contrat

Les tests lisent **le fichier de l'enseignant**, pas une copie de ses règles. Une erreur de lecture de notre part ne peut donc pas se retrouver à la fois dans le code et dans les tests.

1. `tests/TestCase.php` : `call()`, par où passe chaque requête de test, donne la réponse à `Tests\ContratApi`.
2. `tests/ContratApi.php` retrouve la route dans le contrat, puis vérifie :
   - que le **statut** y est prévu ;
   - les **en-têtes** obligatoires (`Retry-After`, `WWW-Authenticate`…) ;
   - le **corps**. OpenAPI 3.1 décrit les réponses en JSON Schema, donc un validateur JSON Schema (`opis/json-schema`) suffit. Un champ en trop, oublié, mal nommé ou du mauvais type fait échouer le test, **même s'il vérifiait autre chose**.
3. `tests/Feature/ContratTest.php` regarde l'ensemble :
   - les 55 routes sont toutes écrites, sauf celles de la liste `A_VENIR`. Elle ne peut que raccourcir : une route écrite mais laissée dans la liste fait aussi échouer le test ;
   - aucune de nos routes n'est en dehors du contrat ;
   - toutes les routes réservées aux membres répondent 401 sans jeton ;
   - **le vérificateur lui-même** refuse bien chaque écart. Sans ce test, un vérificateur qui accepterait tout passerait inaperçu.

Ce que ces tests **ne prouvent pas** : le *sens* des réponses (un score faux mais bien formé passe), vérifié par les tests de chaque fonctionnalité, et le comportement d'un vrai serveur. Pour cela, les principales routes ont aussi été appelées en HTTP sur un clone neuf.

**Mémoire** : donner au validateur un schéma par réponse, chacun avec sa copie des composants, prenait près de 100 Mo. Tous les schémas sont donc dans un seul document : 1,6 Mo, mesuré sur les 180 schémas du contrat.

## B. Ce qui est commun à toutes les routes

| Règle du contrat | Comment | Fiche |
|---|---|---|
| tout sous `/api/v1`, l'application web sous `/api/v1/app` | `apiPrefix` dans `bootstrap/app.php`, `routes/api.php` | [01](01-installation-api.md) |
| l'objet à la racine, sans `data` ; identifiants en **chaîne** ; `bibliotheque` et `adresse` à plat | `JsonResource::withoutWrapping()`, les Resources, `Adresse::designation()` | |
| listes `{lot, taille, total, elements}` | `ListeRequest`, `LotResource` | [13](13-marque-pages.md) |
| erreurs : 21 codes, une par champ, 404 pour ce qui est à un autre | `ErreurApi`, `bootstrap/app.php`, Policies en `denyAsNotFound()` | [04](04-format-des-erreurs.md) |
| textes gardés tels quels, espaces compris | `TrimStrings` et `ConvertEmptyStringsToNull` coupés sur `/api`, `App\Rules\Texte` | [04](04-format-des-erreurs.md) |
| **jeton Bearer**, jamais de cookie | `AuthController`, `config/sanctum.php` | [11](11-comptes.md) |
| au moins 60 requêtes par minute et par IP | limites nommées, `trustProxies` pour ngrok | [22](22-limite-de-debit.md) |
| bibliothèque citée : mal écrite 422, inconnue 404 | `App\Babel\Designation` | [13](13-marque-pages.md) |
| V18 : l'application web retire ce qu'on a signalé, pas le serveur | `GET /app/moi/signalements` | [15](15-signalements.md) |
| longueurs maximales | un seul endroit : `App\Babel\Contrat` | |
| base de données | une nouvelle migration | [MLD](../correspondance-mld.md) |

## C. Les 9 dernières routes (écrites le 2 décembre, [fiche 32](32-reseau.md))

★ = story *Indispensable*, donc probablement vérifiée par le testeur. C'est **déduit** du cahier des charges : la liste exacte n'est pas publiée.

| ★ | Route | Ce qu'il faut | Besoin de l'annuaire |
|---|---|---|---|
| ★ | `POST /api/v1/lectures` | de 1 à 50 adresses en un appel : `texte` ou `erreurs` pour chacune, dans l'ordre, toujours 200 | non |
| ★ | `GET /app/infos` | identité, inscriptions, constantes du moteur, limites, `reseau`, `temps_reel` (paramètres de Reverb, `null` si `BROADCAST_CONNECTION` n'est pas `reverb`) | non |
| ★ | `POST /app/recherches-reseau` | 202, le résultat d'ici, et une tâche par pair en ligne (#33) | oui |
| ★ | `GET /app/recherches-reseau/{identifiant}` | l'état de la recherche, gardé 10 minutes en **cache**, pas en base | oui |
|   | `GET /app/bibliotheques` | la nôtre en premier, sans appel réseau | oui |
|   | `GET /app/bibliotheques/{identifiant}/collections` et `…/collections/{id}` (2 routes) | celles d'un pair (#36), leurs pages filtrées avec `POST /lectures` | oui |
|   | `GET /app/bibliotheques/{identifiant}/pages-populaires` | celles d'un pair, filtrées de la même façon | oui |
|   | `GET /app/moi/import` | combien d'adresses restent à convertir | non |

**Avec le client réseau (#34), les routes déjà écrites lisent aussi chez les pairs :** la page d'un pair (`GET /app/pages/{adresse}?bibliotheque=…`), le passage d'un lien court, la conversion des adresses importées, et les textes bannis dans les pages des pairs au moment de publier.

## D. Points à trancher ou à demander

1. **Dépôt en sous-dossier.** Le correcteur lance `composer install`, mais notre `composer.json` est dans `backend/`, pas à la racine. Les README commencent par `cd backend`. **À demander à l'enseignant.**
2. **Mode `page` dans l'historique.** Le MLD dit `exact | bruit`, le contrat ajoute `page`. J'ai suivi le contrat, plus récent et vérifié par le testeur ([24](24-historique-des-recherches.md)).
3. **Cookie ou jeton.** Le tuto montre le cookie, le contrat impose le jeton : j'ai suivi le contrat. Ce qu'on y gagne et ce qu'on y perd est dans la fiche [11](11-comptes.md), et c'est une question d'oral probable.
4. **Connexion GitHub.** Pas dans le contrat, gardée en plus. Le retour de GitHub remet au front un code à usage unique, qu'il échange contre un jeton par `POST /app/auth/github`, notre seule route hors contrat ([12](12-connexion-github.md), justification complète dans [`ecarts-au-contrat.md`](../ecarts-au-contrat.md)). Le contrat ne prévoit pas non plus qu'un membre n'ait pas de mot de passe : il supprime donc son compte en confirmant son pseudo ([18](18-modifier-supprimer-compte.md)).
5. **Pseudo déjà pris.** Le contrat ne donne l'exemple que de l'email. J'ai choisi la même réponse : 409 `ERR_ALREADY_EXISTS`, champ `pseudo`.
6. **`TrimStrings`.** Le contrat donne la liste des champs dont il faut garder les espaces, mais `adresse` n'y est pas. Une adresse suivie d'un espace serait alors corrigée en silence, alors que F5 doit la refuser. J'ai donc coupé `TrimStrings` sur toute l'API.

## E. Le dépôt s'installe-t-il chez le correcteur ?

Essai du 1er décembre dans un clone neuf, avec les changements en cours, sans `.env` au départ et **sans `npm`** :

| Commande (dans `backend/`) | Résultat |
|---|---|
| `composer install` | OK |
| `cp .env.example .env`, `php artisan key:generate`, `php artisan babel:cle` | OK |
| `php artisan migrate:fresh --seed` | OK. **Échoue sans `babel:cle`** : le seed publie l'empreinte de la clé |
| `php artisan babel:verifier` | « Tout est prêt » |
| `php artisan test` | **479 tests verts**, sans build |

L'installation ne modifie aucun fichier suivi par git. Les essais de départ échouaient faute du manifeste Vite et par manque de mémoire ; la fiche [10](10-integration-continue.md) explique ce qui a changé.

Le seed crée une collection publique, dont le testeur a besoin, et **un seul faux pair, hors ligne**. Les anciens pairs fictifs étaient « en ligne » : la recherche réseau aurait essayé de les appeler.

## F. La suite

1. ~~`POST /lectures`, `GET /app/infos`, la recherche réseau, le client réseau, les autres routes~~ : faits le 2 décembre.
2. ~~S'annoncer à l'annuaire, lancer le testeur~~ : fait le 2 décembre, 62/62.
3. ~~Reverb~~ : fait le 2 décembre ([fiche 32](32-reseau.md), « Le temps réel »).
