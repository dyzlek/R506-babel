# 13 · Marque-pages (issue #18 : M2, M3, M13, règle 7)

## Ce qui est fait

Sous `/api/v1/app/moi/marque-pages`, pour le membre connecté :

| Route | Rôle |
|---|---|
| `GET` | mes marque-pages, filtrés par `bibliotheque` et/ou par `livre` |
| `POST` (`adresse`, `bibliotheque` et `titre` facultatifs) | 201 |
| `PATCH /{id}` (`titre`) | renommer ; `null` retire le titre |
| `DELETE /{id}` | 204 |

Réponse : `{id, bibliotheque, adresse, titre, a_convertir, cree_le}`.

- **F5 d'abord** (`App\Babel\Designation`) : un livre est refusé (règle 4). Si un autre champ est faux, toutes les erreurs arrivent d'un coup, adresse comprise.
- `bibliotheque` absente ou à notre nom : c'est la nôtre. Mal écrite : 422. Inconnue : 404 `ERR_UNKNOWN_LIBRARY` (M13).
- `Adresse::enregistrer()` : l'adresse n'est enregistrée qu'une fois, même si plusieurs membres la gardent (règle 2).
- Page déjà gardée : **409 `ERR_ALREADY_EXISTS`**, champ `adresse`.
- **Listes par lots** (ici et partout ailleurs) : `{lot, taille, total, elements}`, avec `lot` ≥ 1 et `taille` de 1 à 50 (20 par défaut). Une valeur hors limites donne 422 : on ne la corrige pas en silence. C'est `ListeRequest` qui vérifie, et `LotResource` qui met en forme.

## Pourquoi

- **404 et non 403 pour celui d'un autre** (contrat) : un 403 dirait qu'il existe. Un test vérifie que la réponse est exactement la même que pour un numéro inconnu. **Pas d'exception pour l'admin** : un marque-page est privé (règle 7).
- **Le filtre par livre** (règle 3) se sert de la colonne `empreinte_livre` : pas besoin de chercher dans le texte des adresses.
- **On laisse la base trancher le doublon** (index unique) plutôt que de vérifier avant d'écrire : deux requêtes simultanées ne passent pas toutes les deux.
- **M13** : une page d'une autre bibliothèque se garde comme une page d'ici. Seule la colonne `bibliotheque_id` change.
- **`a_convertir`** : vrai si l'adresse vient d'un import et désigne encore l'ancienne bibliothèque ([25](25-export-import.md)). Toujours faux pour une page gardée ici, même chez un pair.

## Tests

`tests/Feature/Api/MarquePagesTest.php`, dont le N+1. Bruno : dossier `Marque-pages`.
