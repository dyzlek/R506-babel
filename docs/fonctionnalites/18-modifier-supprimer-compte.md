# 18 · Modifier et supprimer son compte (issue #17 : M9, M10, règle 19)

## Ce qui est fait

Deux routes réservées au membre connecté, dans `CompteController` :

| Route | Rôle | Réponse |
|---|---|---|
| `PATCH /api/v1/app/moi` | M9 : changer de pseudo, d'email et/ou de mot de passe | 200 et le profil |
| `DELETE /api/v1/app/moi` | M10 : supprimer son compte | 204 |

- **Ce qui n'est pas envoyé ne change pas.** Aucun champ connu : 422, avec `champ: null`.
- **`mot_de_passe_actuel`** est demandé pour changer d'email ou de mot de passe : absent, c'est 422 ; faux, c'est **401 `ERR_INVALID_CREDENTIALS`**. Changer seulement de pseudo ne le demande pas, et renvoyer son propre email non plus.
- Pseudo ou email déjà pris : 409 `ERR_ALREADY_EXISTS`.
- **Changer de mot de passe coupe les autres accès** : tous les jetons sauf celui de l'appel, et toutes les sessions web.
- **Supprimer** demande `mot_de_passe` (absent 422, faux 401). Les jetons et les sessions sont coupés, puis le compte est supprimé. Les **cascades** de la base effacent marque-pages, collections, annotations, votes, recherches et liens courts. Les signalements restent, **sans auteur** (`nullOnDelete`).
- **Compte GitHub sans mot de passe** (pas prévu par le contrat) : il confirme la suppression en retapant son **`pseudo`**. Il peut aussi se choisir un mot de passe sans en donner un ancien.

## Pourquoi

- **Aucun id dans l'URL** : c'est toujours *mon* compte, l'identité vient du jeton. Il n'y a personne d'autre à viser, donc pas besoin de Policy.
- **Redemander le mot de passe** : avec un jeton volé, on ne peut pas s'approprier le compte en changeant d'email ou de mot de passe.
- **Le mot de passe est vérifié avant les doublons** : sinon, un jeton volé permettrait de savoir quels emails ont un compte.
- **401 pour un mot de passe faux** (contrat) : une règle de validation répondrait 422. D'où la vérification dans le contrôleur, et non dans la FormRequest.
- **Couper les autres accès** : si le mot de passe a fui, l'intrus perd l'accès dès qu'on le change.
- **Effacer les jetons à la main** : la table `personal_access_tokens` n'a pas de clé étrangère (relation polymorphe), la base ne les effacerait pas.
- **`role` n'est pas modifiable** : il n'est ni dans les règles, ni dans `#[Fillable]`. Un test le vérifie.
- **Un compte GitHub doit pouvoir être supprimé** : le RGPD donne le droit d'effacer ses données. Sans cette autre confirmation, il ne pourrait jamais le faire.
- **Les signalements restent** (règle 19) : ils servent à la modération, pas à leur auteur.

## À savoir

Les écrans Blade du starter kit (`/settings/profile`…) existent encore pour la double authentification et les passkeys. L'application web Angular ne s'en sert pas.

## Tests

`tests/Feature/Api/CompteTest.php`. Ces tests utilisent un **vrai jeton** et pas `actingAs()` : il en faut un pour vérifier que seul celui de l'appel est gardé. Bruno : dossier `Compte`.
