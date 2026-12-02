# Écarts assumés au contrat d'API commun

Le contrat v1.1.0 ([`contrat/openapi.yaml`](contrat/openapi.yaml)) fait foi. Notre bibliothèque en écrit **les 55 routes**, et les tests comparent chaque réponse au contrat (`backend/tests/ContratApi.php`). Ce fichier liste tout ce qui va **au-delà**, avec la raison. Rien ici ne change une route ou une réponse du contrat.

## `POST /api/v1/app/auth/github` : la seule route en plus

**Ce qu'elle fait.** Elle échange le code à usage unique remis au retour de GitHub contre un jeton Sanctum. Sa réponse a **exactement la forme** de `POST /app/auth/connexion` (schéma `Session` du contrat). Un code inconnu, expiré ou déjà utilisé reçoit le même 401 `ERR_INVALID_CREDENTIALS` qu'un mauvais mot de passe.

**Pourquoi elle existe.**

1. **La connexion GitHub est un choix de notre bibliothèque** (décision #4 du 18 novembre, validée par l'enseignant). Le contrat ne la prévoit pas, mais ne l'interdit pas : il fixe ce que toutes les bibliothèques doivent savoir faire, pas ce qu'une bibliothèque peut faire en plus.
2. **Le contrat impose des jetons Bearer** pour l'application web. Or le retour de GitHub est une **redirection du navigateur** (`GET /auth/github/callback`) : on ne peut pas y répondre un jeton en JSON. Il faut une étape de plus.
3. **Mettre le jeton directement dans l'adresse du front serait dangereux** : un jeton vit longtemps et donne accès au compte, et il resterait dans l'historique du navigateur. On y met à la place un **code** :
   - court : 60 secondes ;
   - à usage unique : `Cache::pull` le lit et l'efface d'un coup ;
   - aléatoire : 64 caractères ;
   - rangé haché, en SHA-256 ;
   - placé dans le **fragment** (`#code=`), que le navigateur n'envoie jamais à un serveur.

   C'est le principe du « code d'autorisation » d'OAuth, appliqué entre notre serveur et notre front.
4. **Elle est sous `/app`, la porte de l'application**, et pas sous la porte réseau. Les autres bibliothèques ne la voient pas et n'en ont pas besoin : le réseau reste exactement celui du contrat.

**Comment on s'assure qu'il n'y en a pas d'autre.** Le test « aucune de nos routes n'est en dehors du contrat » (`backend/tests/Feature/ContratTest.php`) échoue si une route sous `/api/v1` n'est ni dans le contrat ni dans la liste `HORS_CONTRAT`, qui ne contient que celle-ci.

**Code** : `App\Auth\CodesDeConnexion`, `AuthController::github()`, `Auth\GithubController`. **Tests** : `backend/tests/Feature/Auth/GithubTest.php`. **Détail** : [fiche 12](fonctionnalites/12-connexion-github.md). **Essai** : `bruno/Compte/Connexion GitHub (code expiré).bru`.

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
