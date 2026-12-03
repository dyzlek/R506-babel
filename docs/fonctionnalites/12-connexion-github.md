# 12 · Se connecter avec GitHub (issue #4, décision du groupe du 18 novembre)

## Ce qui est fait

Email + mot de passe **et** « Se connecter avec GitHub » (Socialite 5).

- `Auth\GithubController` : `GET /auth/github/redirect` (aller) et `GET /auth/github/callback` (retour), dans `routes/web.php`, avec `throttle:10,1,oauth`.
- Rapprochement par **`users.github_id`** (nullable, unique, hors `#[Fillable]`), **jamais par email**.
- Un email déjà pris par un compte local : refus `ERR_OAUTH_EMAIL_TAKEN`.
- `password` nullable : un membre venu de GitHub n'a pas de mot de passe.
- Inscriptions fermées et suspension appliquées aussi ici.
- Retour toujours vers `config('app.frontend_url')` : réussite en `/connexion/github#jeton=…`, échec en `/connexion?erreur=CODE`.
- **Le jeton Sanctum est remis au front dans le fragment** de l'adresse : aucune route en plus du contrat (liste `HORS_CONTRAT` vide dans `ContratTest`). Avant le 2 décembre au soir, le fragment portait un code échangé par `POST /app/auth/github`, route retirée.

## Pourquoi

- **Flux par code d'autorisation** : le secret client ne passe jamais par le navigateur. Le code s'échange contre un jeton de serveur à serveur.
- **Le `state`** relie l'aller et le retour (protection contre un retour falsifié). C'est pour ça que les routes sont dans `web.php` : il faut la session pour garder le state. Jamais `->stateless()`.
- **Pas de rapprochement par email** : nos emails ne sont pas vérifiés. Quelqu'un pourrait créer chez nous un compte avec l'email d'un autre, puis se faire relier au GitHub de la vraie personne. L'identifiant GitHub, lui, est stable et sûr.
- **On ne garde pas le jeton GitHub** : une donnée qu'on ne stocke pas ne peut pas fuir.
- **Adresse de retour lue dans la config**, jamais dans la requête : sinon, redirection ouverte.
- **Le contrat commun ne prévoit pas GitHub**, mais ne l'interdit pas. L'API n'accepte que les **jetons** Bearer (contrat). Avant, le retour de GitHub ouvrait une session Laravel que l'API ignorait : la connexion GitHub ne servait à rien. Maintenant :
  1. au retour, le serveur crée un jeton Sanctum (`createToken`) et note la connexion (événement `Login`, A1) ;
  2. il renvoie le navigateur vers le front avec le jeton **dans le fragment** (`#jeton=…`). Le navigateur n'envoie jamais le fragment à un serveur : le jeton ne finit ni dans un journal, ni dans un en-tête `Referer` ;
  3. le front le lit, le range, puis l'efface de l'adresse (`history.replaceState`) : il ne reste pas dans l'historique.
  Deux protections de plus : la redirection porte `Cache-Control: no-store` et `Referrer-Policy: no-referrer`, et tous nos jetons expirent au bout de 30 jours (`config/sanctum.php`, effacés chaque nuit par `sanctum:prune-expired`). Un jeton qui aurait fui ne vaut donc pas pour toujours.
  Pourquoi plus de code à échanger ? Un code de 60 s protégeait un peu mieux une fuite du fragment, mais demandait une route que le contrat n'a pas. Effacer le fragment tout de suite couvre le risque principal (l'historique), et l'API reste exactement celle du contrat.
- Un pseudo GitHub va jusqu'à 39 caractères, le contrat s'arrête à 30 : il est raccourci, en gardant la place d'un nombre s'il est déjà pris.
- *Si GitHub est en panne ?* Les comptes email + mot de passe se connectent toujours. Un compte GitHub peut aussi se choisir un mot de passe ([18](18-modifier-supprimer-compte.md)).

## Tests

`tests/Feature/Auth/GithubTest.php` (Socialite simulé) : création, rapprochement par identifiant, refus, et le jeton remis dans le fragment (jamais dans la partie envoyée aux serveurs), qui ouvre bien le compte.
