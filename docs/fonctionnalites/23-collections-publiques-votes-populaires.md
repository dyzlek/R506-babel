# 23 · Collections publiques, votes et pages populaires (issue #27 : V13, B3, B4, M7)

## Ce qui est fait

### V13 · B3 : collections publiques (sans compte, porte réseau)

- `GET /api/v1/collections` : les collections **publiques et non masquées**, la plus récemment modifiée d'abord, par lots : `{id, nom, description, nombre_pages, maj_le}`. Sans leur auteur.
- `GET /api/v1/collections/{id}` : la même chose, avec ses pages `{position, bibliotheque, adresse}`. Privée, masquée ou inconnue : **la même réponse 404**.
- **Règle 18** : une page qui contient un texte banni disparaît, et n'est plus comptée dans `nombre_pages`. Les autres gardent leur position : on ne renumérote pas (contrat).

### M7 : voter pour ou contre une page (membre)

- `PUT /api/v1/app/pages/{adresse}/vote` avec `{"valeur": 1}` ou `{"valeur": -1}`, de vrais nombres JSON. `?bibliotheque=` vise une page d'ailleurs (M13).
- `DELETE` sur le même chemin retire le vote. Sans vote à retirer, la réponse est la même.
- Les deux répondent 200 `{bibliotheque, adresse, mon_vote, score}` : l'application web n'a rien à relire.
- `GET /api/v1/app/moi/votes` : mes votes.

### B4 : pages populaires (sans compte, porte réseau)

- `GET /api/v1/pages-populaires?taille=20` → `{elements: [{bibliotheque, adresse, score}]}`, 50 pages au plus.
- **score = somme des votes (+1 / −1) + nombre de marque-pages**.
- Les pages d'**autres bibliothèques** y figurent aussi : ce sont les pages que **nos** membres aiment (CDC et exemple du contrat). Une page qui contient un texte banni n'y est pas.

## Pourquoi

- **Deux routes séparées** : `/collections` montre celles de tout le monde, `/app/moi/collections` montre *les miennes*, privées comprises. Mélanger les deux dans une même route ferait dépendre la réponse de qui la demande, avec un risque de fuite.
- **Rien sur l'auteur** (contrat) : `CollectionPubliqueResource` est différente de `CollectionResource`.
- **404 pour une collection privée**, comme pour une inconnue : on ne révèle pas qu'elle existe.
- **PUT pour voter** : on pose « mon vote sur cette page ». Envoyé deux fois, il donne le même état (idempotent). Revoter change la valeur, on ne cumule pas (règle 10 : clé composée `(user_id, adresse_id)`).
- **`upsert` pour voter** : **une** requête qui crée la ligne si elle manque, sinon change la valeur. On passe par la table plutôt que par `syncWithoutDetaching`, qui voulait dater une colonne `updated_at` que `votes` n'a pas.
- **Les pages populaires sont calculées, jamais stockées** (règle 10) : `withSum('votes', 'valeur')` + `withCount('marquePages')` dans **une seule** requête SQL. Un total anonyme : on ne dit ni qui a voté, ni qui garde la page.
- **Un marque-page compte comme un vote pour** : le CDC dit « à partir des votes et du nombre de marque-pages » sans donner la formule. **Choix du groupe**, à défendre ou à changer (une ligne dans `PagesPopulairesController`).
- **Le score est calculé à un seul endroit** (`Adresse::score()` et la portée `avecScore()`). La page lue, le vote et les pages populaires donnent donc toujours le même.
- **N+1** : la liste des collections publiques se fait en un nombre fixe de requêtes, quel que soit le nombre de collections (test).

## Reste à faire

Les collections et pages populaires **des autres bibliothèques** (V21, #36), en relisant leurs pages pour écarter celles qui contiennent un texte banni chez nous.

## Tests

`tests/Feature/Api/DecouverteTest.php`. Bruno : dossier `Decouverte`.
