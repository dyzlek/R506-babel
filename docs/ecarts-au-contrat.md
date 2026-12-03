# Écarts assumés au contrat d'API commun

Le contrat v1.1.0 ([`contrat/openapi.yaml`](contrat/openapi.yaml)) fait foi. Notre bibliothèque en écrit **les 55 routes**, et les tests comparent chaque réponse au contrat (`backend/tests/ContratApi.php`). Ce fichier dit ce qui se trouve **à côté** de l'API, avec la raison. Rien ici ne change une route ou une réponse du contrat.

## Aucune route en plus

Toutes nos routes sous `/api/v1` sont dans le contrat. Le test « aucune de nos routes n'est en dehors du contrat » (`backend/tests/Feature/ContratTest.php`) échoue si l'une d'elles n'y est pas ; sa liste `HORS_CONTRAT` est vide.

**La connexion GitHub, choix de notre bibliothèque** (décision #4 du 18 novembre, validée par l'enseignant), n'ajoute pas de route à l'API. Le contrat impose des jetons Bearer, mais le retour de GitHub est une redirection du navigateur : on ne peut pas y répondre un jeton en JSON. Le serveur crée donc le jeton Sanctum et renvoie le navigateur vers le front, le jeton **dans le fragment** de l'adresse (`/connexion/github#jeton=…`) :

- le navigateur n'envoie jamais le fragment à un serveur : le jeton ne finit ni dans un journal, ni dans un en-tête `Referer` ;
- le front le lit, le garde, puis l'efface de l'adresse avec `history.replaceState` : il ne reste pas dans l'historique ;
- la redirection porte `Cache-Control: no-store` et `Referrer-Policy: no-referrer` ;
- comme tous nos jetons, il expire au bout de **30 jours** (`config/sanctum.php`, le contrat ne fixe pas de durée) : un jeton qui aurait fui ne vaut pas pour toujours. Expiré, il reçoit le 401 `ERR_UNAUTHENTICATED` du contrat (« jeton invalide ou révoqué »).

Jusqu'au 2 décembre, le fragment portait un code de 60 secondes, que le front échangeait contre le jeton par `POST /app/auth/github`, une route hors contrat. Le code protégeait un peu mieux (une fuite ne vaut qu'une minute et une fois), mais coûtait une route que les autres bibliothèques n'ont pas. Effacer le fragment tout de suite couvre le risque principal, l'historique.

**Code** : `Auth\GithubController::callback()`. **Tests** : `backend/tests/Feature/Auth/GithubTest.php`. **Détail** : [fiche 12](fonctionnalites/12-connexion-github.md).

## Hors de l'API (`/api/v1`), donc hors du contrat par nature

| Adresse | Pourquoi |
|---|---|
| `GET /auth/github/redirect` et `/auth/github/callback` | L'aller et le retour OAuth. Dans `routes/web.php`, parce qu'ils ont besoin de la session pour le `state` (protection contre un retour falsifié). En cas d'échec, le retour vers le front porte un code court (`/connexion?erreur=ERR_OAUTH_…`), lu par notre application web seulement : ce n'est pas une réponse de l'API. |
| `/admin` | Le back-office Filament (A1 à A11), avec sa propre connexion. `/login` y redirige. |
| `/docs/api` | La documentation de notre API, générée par Scramble. |
| `/` | Une page d'accueil qui dit quelle bibliothèque répond et où aller. |

## Ce que le contrat laisse à chaque bibliothèque, et nos choix

Ce ne sont pas des écarts : le contrat les laisse ouverts. Ils sont expliqués dans les fiches.

- Quotas au-delà du minimum de 60 requêtes par minute ([22](fonctionnalites/22-limite-de-debit.md)).
- Durée de vie d'un lien court de visiteur : 30 jours ([14](fonctionnalites/14-liens-courts.md)).
- Score des pages populaires = votes + marque-pages ([23](fonctionnalites/23-collections-publiques-votes-populaires.md)).
