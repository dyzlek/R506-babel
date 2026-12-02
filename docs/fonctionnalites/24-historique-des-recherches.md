# 24 · Historique des recherches (issue #28 : M8, règle 12)

## Ce qui est fait

- `POST /api/v1/app/recherches` est ouverte à tous. Si la requête porte le jeton d'un **membre**, une ligne `recherches` est ajoutée : **texte normalisé**, mode (`exact`, `bruit` ou `page`), portée `locale`.
- Sous `/api/v1/app/moi/recherches` :
  - `GET` : mon historique, la plus récente d'abord ;
  - `DELETE` : le vider (204, même s'il est déjà vide) ;
  - `DELETE /{id}` : effacer une seule recherche. Celle d'un autre donne 404.
- Un visiteur ne laisse **qu'un compteur** (`activites_jour.recherches`, [26](26-statistiques.md)).
- Une recherche arrivée par la **porte réseau** (`POST /api/v1/recherches`) ne laisse **rien**, même avec un jeton de membre.

## Pourquoi

- **Règle 12** : on ne garde que les recherches des membres. Pour un visiteur, ce serait garder des données personnelles sans raison.
- **L'adresse trouvée n'est pas stockée** : la même recherche la redonne (le moteur est déterministe). L'application web relance la recherche quand le membre clique.
- **Le texte normalisé**, pas le texte tapé : c'est lui qui donne l'adresse.
- **Le mode `page`** n'était pas dans le MLD (`exact | bruit`). Le contrat est plus récent et l'accepte : une migration l'ajoute. Sous SQLite, changer une colonne reconstruit la table et oublie les `CHECK` des autres : la migration redéclare donc aussi `portee`. Des tests vérifient ces deux contraintes, et la migration a été essayée sur une copie de la base (aucune ligne perdue, à l'aller comme au retour).
- **Chercher dans ses propres recherches** (`$membre->recherches()->findOrFail()`) rend une Policy inutile : celle d'un autre est introuvable, donc 404.
- La portée `reseau` sera écrite par la recherche sur tout le réseau (V15, issue #33).

## Tests

`tests/Feature/Api/HistoriqueEtStatistiquesTest.php`, bloc « M8 » ; `ModeleDeDonneesTest` pour les `CHECK`. Bruno : `Compte > Mes recherches`.
