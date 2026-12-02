# 12 · Se connecter avec GitHub (issue #4, décision du groupe du 18 novembre)

## Ce qui est fait

Email + mot de passe **et** « Se connecter avec GitHub » (Socialite 5).

- `Auth\GithubController` : `GET /auth/github/redirect` (aller) et `GET /auth/github/callback` (retour), dans `routes/web.php`, avec `throttle:10,1,oauth`.
- Rapprochement par **`users.github_id`** (nullable, unique, hors `#[Fillable]`), **jamais par email**.
- Un email déjà pris par un compte local : refus `ERR_OAUTH_EMAIL_TAKEN`.
- `password` nullable : un membre venu de GitHub n'a pas de mot de passe.
- Inscriptions fermées et suspension appliquées aussi ici.
- Retour toujours vers `config('app.frontend_url')` : réussite en `/connexion/github#code=…`, échec en `/connexion?erreur=CODE`.
- **Le front échange le code contre un jeton** : `POST /api/v1/app/auth/github` `{"code": "…"}` renvoie la même réponse que la connexion par mot de passe (schéma `Session`). C'est la seule route en dehors du contrat (liste `HORS_CONTRAT` dans `ContratTest`). Fait le 2 décembre.

## Pourquoi

- **Flux par code d'autorisation** : le secret client ne passe jamais par le navigateur. Le code s'échange contre un jeton de serveur à serveur.
- **Le `state`** relie l'aller et le retour (protection contre un retour falsifié). C'est pour ça que les routes sont dans `web.php` : il faut la session pour garder le state. Jamais `->stateless()`.
- **Pas de rapprochement par email** : nos emails ne sont pas vérifiés. Quelqu'un pourrait créer chez nous un compte avec l'email d'un autre, puis se faire relier au GitHub de la vraie personne. L'identifiant GitHub, lui, est stable et sûr.
- **On ne garde pas le jeton GitHub** : une donnée qu'on ne stocke pas ne peut pas fuir.
- **Adresse de retour lue dans la config**, jamais dans la requête : sinon, redirection ouverte.
- **Le contrat commun ne prévoit pas GitHub**, mais ne l'interdit pas. L'API n'accepte que les **jetons** Bearer (contrat). Avant, le retour de GitHub ouvrait une session Laravel que l'API ignorait : la connexion GitHub ne servait à rien. Maintenant :
  1. au retour, le serveur crée un **code à usage unique** (`App\Auth\CodesDeConnexion`) : 64 caractères aléatoires, valable **60 secondes**, rangé **haché** dans le cache ;
  2. il renvoie le navigateur vers le front avec le code **dans le fragment** (`#code=…`). Le navigateur n'envoie jamais le fragment à un serveur : le code ne finit ni dans un journal, ni dans un en-tête `Referer` ;
  3. le front l'échange aussitôt contre un jeton Sanctum. `Cache::pull` lit et efface d'un coup : un code rejoué ne vaut plus rien.
  Pourquoi pas le jeton directement dans l'URL ? Un jeton vit longtemps et donne accès au compte ; il traînerait dans l'historique du navigateur. Le code ne vaut qu'une fois et une minute : c'est le principe du « code d'autorisation » d'OAuth, appliqué entre notre serveur et notre front. Code inconnu, expiré ou déjà utilisé : le même 401 vague `ERR_INVALID_CREDENTIALS` qu'un mot de passe faux.
- Un pseudo GitHub va jusqu'à 39 caractères, le contrat s'arrête à 30 : il est raccourci, en gardant la place d'un nombre s'il est déjà pris.
- *Si GitHub est en panne ?* Les comptes email + mot de passe se connectent toujours. Un compte GitHub peut aussi se choisir un mot de passe ([18](18-modifier-supprimer-compte.md)).

## Tests

`tests/Feature/Auth/GithubTest.php` (Socialite simulé) : création, rapprochement par identifiant, refus, et l'échange du code (usage unique, expiration à 60 s, code inventé, compte suspendu entre-temps).
