# 06 · Chercher un texte (issue #11)

## Ce qui est fait

Corps `{"texte": "…", "mode": "exact" | "bruit" | "page"}` → `{bibliotheque, texte_normalise, mode, adresse}`. Deux portes, même réponse :

| Route | Ce qu'elle garde |
|---|---|
| `POST /api/v1/recherches` (pairs) | rien du tout |
| `POST /api/v1/app/recherches` (application web) | l'historique du membre ([24](24-historique-des-recherches.md)) et le compteur du jour ([26](26-statistiques.md)) |

- `App\Babel\RechercheLocale` fait le travail des deux portes : **normaliser** (F3), puis `$moteur->chercher($texte, $mode)` (F2).
- `ChercherTexteRequest` vérifie le mode. Les autres erreurs viennent du moteur, **après** la normalisation.
- **Une seule erreur à la fois**, dans cet ordre (contrat) : le mode, le texte vide, la longueur.
- En mode `page`, le texte doit faire exactement 3 200 caractères (`ERR_INVALID_PAGE_LENGTH` sinon) et ses espaces sont gardés. `chercher(lire($adresse), 'page')` redonne la même adresse.
- **Pas de position** dans la réponse.

## Pourquoi

- **POST et pas GET** : un texte de 3 200 caractères accentués, encodé dans l'URL, dépasse la longueur que beaucoup de serveurs acceptent. Rien n'est créé, donc la réponse est 200 et non 201.
- **On renvoie le texte normalisé** : le front sait ce qui a vraiment été cherché, et il en a besoin pour surligner le passage.
- **Pas de position** (décision du CDC) : la surbrillance est un calcul du navigateur (F4 `localiser`). Le serveur ne renvoie que l'adresse.
- **Rien n'est gardé sur la porte réseau** : un pair relaie la recherche d'un de ses visiteurs. Ce n'est pas un de nos membres, et sa bibliothèque la compte déjà.
- **Le mode `page`** retrouve une page entière. L'import s'en servira pour convertir les adresses ([25](25-export-import.md)). Le MLD n'avait que `exact` et `bruit` : une migration ajoute `page` à la colonne `recherches.mode`.
- **La page de 3 200 espaces existe** : c'est pour elle que le texte n'est pas `required` (cette règle refuse un texte fait d'espaces). Un test le vérifie.

## Tests

`tests/Feature/Api/ChercherTexteTest.php`. Bruno : dossier `Recherche`.
