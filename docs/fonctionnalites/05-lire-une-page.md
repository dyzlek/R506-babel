# 05 · Lire une page (issue #10)

## Ce qui est fait

Deux portes, sans compte :

| Route | Pour qui | Réponse |
|---|---|---|
| `GET /api/v1/pages/{adresse}` (`PageController`) | les autres bibliothèques | `{bibliotheque, adresse, texte}`, rien d'autre |
| `GET /api/v1/app/pages/{adresse}` (`LirePageController`) | notre application web | la page, plus `adresse_livre`, `score`, `mon_vote`, `marque_page` et `annotations` |

- Dans les deux cas : **F5 d'abord** (`Designation::exigerUnePage()`), puis `$moteur->lire($adresse)` (F1).
- `App\Babel\ContextePage` rassemble ce que nos membres ont laissé sur la page. Il **cherche** l'adresse sans l'enregistrer : lire n'écrit rien (sauf le compteur du jour).
- `?bibliotheque=babel-7` lit chez un pair : mal écrit = 422, inconnu = 404 `ERR_UNKNOWN_LIBRARY`.
- **Pas encore fait** : la lecture chez un pair (issue #34). En attendant, la réponse est **502 `ERR_PEER_UNREACHABLE`**, comme pour un pair en panne. Jamais notre propre texte à la place : avec une autre clé, ce serait une fausse page.
- Depuis l'issue #30, chaque lecture ajoute 1 au compteur du jour (voir [26](26-statistiques.md)).
- Depuis l'issue #26, la route est sous la limite de débit publique (voir [22](22-limite-de-debit.md)).

## Pourquoi

- **Deux portes pour une même page** : un pair n'a pas besoin des annotations ni des votes de nos membres, ce sont les nôtres. Notre application web, elle, reçoit tout en **un seul appel** au lieu de quatre.
- **`$request->user('sanctum')` et pas le middleware `auth:sanctum`** : la route reste ouverte aux visiteurs, mais reconnaît un membre s'il envoie son jeton.
- **Notre validateur décide avant le moteur** : c'est la règle commune (F5), et elle donne nos messages en français, au même format.
- **Le moteur est injecté**, jamais `new Moteur()` : il a besoin de la clé, et seul le service provider du paquet sait la lire dans la configuration.
- **Rien en base** (règle 1) : le texte se recalcule à partir de l'adresse en 1 à 2 ms.
- Une adresse ne contient pas de `/` : le paramètre de route par défaut (`[^/]+`) suffit.
- **Jamais un modèle brut en réponse** : la Resource est le contrat. Renommer un champ casserait le réseau, donc on le change à un seul endroit, en connaissance de cause.

## Tests

`tests/Feature/Api/LirePageTest.php` : les deux portes, livre refusé, 422 / 404, vote et marque-page du membre, `?bibliotheque=`, 502 pour un pair. Les annotations sont dans `AnnotationsTest`. Bruno : dossier `Pages`.
