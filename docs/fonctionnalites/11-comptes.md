# 11 · Comptes : inscription, connexion, jetons (issue #16 : V19, M1)

## Ce qui est fait

Tout passe par des **jetons Sanctum**, comme le demande le contrat. L'API n'accepte aucun cookie.

| Route (`/api/v1/app…`) | Réponse |
|---|---|
| `POST /auth/inscription` (`pseudo`, `email`, `mot_de_passe`) | 201 `{jeton, type: "Bearer", utilisateur}` |
| `POST /auth/connexion` (`email`, `mot_de_passe`) | 200, la même forme |
| `POST /auth/deconnexion` | 204, **seul le jeton de cet appel** est révoqué |
| `GET /moi` | `{id, pseudo, email, role, cree_le}` |

Le client renvoie ensuite `Authorization: Bearer <jeton>` à chaque requête.

- `AuthController`, `InscriptionRequest`, `ConnexionRequest`, `SessionResource`.
- **Inscription** : 403 `ERR_REGISTRATION_CLOSED` si les inscriptions sont fermées (A8), avant même de regarder le formulaire. Pseudo ou email déjà pris : **409 `ERR_ALREADY_EXISTS`**, une erreur par champ (`App\Actions\RefuserDoublons`).
- **Connexion** : email inconnu, mot de passe faux ou compte GitHub sans mot de passe donnent **exactement le même** 401 `ERR_INVALID_CREDENTIALS`. Compte suspendu : 403 `ERR_ACCOUNT_SUSPENDED`, **seulement si le mot de passe est juste**.
- `NoterDerniereConnexion` date `derniere_connexion_le` à chaque connexion (A1, A11).
- Limites : pseudo ≤ 30, mot de passe ≥ 8 caractères, sans autre règle. Ce sont celles du contrat.
- Vérification de l'email et réinitialisation du mot de passe **retirées** : le CDC les écarte.

## Pourquoi

- **Un jeton et pas la session par cookie.** C'est le contrat qui l'impose : toutes les applications web doivent pouvoir parler à toutes les bibliothèques de la même façon. Les deux ont un défaut, à savoir expliquer :
  - un **cookie HttpOnly** ne se lit pas en JavaScript (un script injecté ne peut pas le voler), mais le navigateur l'envoie tout seul, d'où le besoin d'une protection **CSRF** ;
  - un **jeton** n'est jamais envoyé tout seul (pas de CSRF), mais l'application web doit le garder quelque part, et un script injecté (**XSS**) peut le lire. Il faudra donc soigner la protection XSS d'Angular.
- **Une session du site n'ouvre pas l'API.** Par défaut, `auth:sanctum` accepte aussi la session web. On l'a coupé (`guard => []` et `stateful => []` dans `config/sanctum.php`). Sinon, un administrateur connecté à `/admin` pourrait être visé par une attaque CSRF sur l'API, qui n'a pas de protection contre ça. Un test le vérifie.
- **La base ne garde que le SHA-256 du jeton** : une fuite de la base ne donne aucun jeton utilisable. Le jeton en clair n'est montré qu'une fois.
- **Refus vague** : le même message pour un email inconnu et pour un mot de passe faux. C'est une protection **partielle**, à savoir dire. Un email inconnu répond plus vite (aucun mot de passe à comparer), et l'inscription répond 409 pour un email pris, comme le veut le contrat. Les limites de débit ralentissent ceux qui essaieraient d'en profiter.
- **409 et non 422 pour un doublon** : la requête est bien formée, c'est l'état de la base qui la refuse. L'**index unique** tranche si deux inscriptions arrivent en même temps : le contrôleur transforme cette erreur en 409, pas en 500.
- **Deux limites sur la connexion** : 5 essais par minute pour un email et une IP (contre qui vise un compte), et 30 par minute pour une IP (contre qui essaie plein d'emails). L'inscription est limitée à 20 par minute.
- **`role` n'est jamais lu** dans la requête : on ne devient pas administrateur en l'ajoutant.
- **Authentification ≠ autorisation** : `auth:sanctum` dit *qui* envoie la requête (401 sinon), une Policy dit *s'il a le droit*.

## À savoir

Fortify (les routes `/login`, `/register` et les pages Blade du starter kit) a été **retiré le 2 décembre** : l'application web passe par `POST /api/v1/app/auth/inscription` et `/connexion` (jetons), le back-office a sa propre connexion Filament. La vérification du mot de passe est dans `App\Auth\VerifierIdentifiants`.

## Tests

`tests/Feature/Api/ComptesTest.php`. Bruno : dossier `Compte` (« Se connecter » range le jeton dans `{{jeton}}`).
