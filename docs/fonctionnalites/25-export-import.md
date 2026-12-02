# 25 · Export et import du compte (issue #29 : M11, M12, règle 20)

## Ce qui est fait

### M11 : exporter

`GET /api/v1/app/moi/export` → un fichier JSON à télécharger, `babel-export-<identifiant>-<date>.json`, en `Cache-Control: no-store`. Il suit le schéma **`ExportCompte`** du contrat (`"format": "babel-export/v1"`) et est fabriqué par `App\Babel\ExportCompte` : profil, marque-pages, collections, annotations, votes, recherches et liens courts.

- **Jamais le mot de passe**, même haché.
- Chaque adresse est donnée avec sa bibliothèque.
- Un lien court vers une de mes collections donne sa **place dans le fichier** (0 pour la première) : notre numéro ne voudrait rien dire ailleurs. Un lien vers la collection d'un **autre** membre n'est pas exporté : le format ne peut pas le décrire.

### M12 : importer

`POST /api/v1/app/moi/import`, le fichier tel quel en JSON → **202** `{importes: {marque_pages, collections, annotations}, fusionnes, a_convertir}`.

1. Plus de 10 Mo : refusé **avant** d'être décodé.
2. `App\Babel\FormatExport` vérifie **tout** le fichier, champs en trop compris. Au moindre problème, rien n'est importé. Chaque erreur est un `ERR_INVALID_IMPORT` qui dit où (`marque_pages[1].adresse`), 100 au plus.
3. `App\Babel\ImportCompte` écrit tout dans **une transaction**.
4. Seuls les marque-pages, collections et annotations sont recréés. Collections et annotations arrivent **privées**.
5. Un marque-page déjà gardé est **fusionné** : le nôtre ne change pas.
6. Une page d'ailleurs garde sa bibliothèque, avec **`a_convertir` = vrai**. Une bibliothèque que nous ne connaissons pas est ajoutée par son identifiant, mais reste « inconnue » (`vue_annuaire_le` nul) tant que l'annuaire ne la donne pas.
7. Un titre, nom ou description trop long pour nos limites est coupé.

## Pourquoi

- **Règle 20** : l'import ne reprend que ce qui a du sens ailleurs. Un vote ou un lien court appartient à la bibliothèque où il a été fait.
- **Privées à l'arrivée** : le membre republie ce qu'il veut, et ce qu'il publie passe par **notre** modération.
- **Pas de règles Laravel `marque_pages.*.adresse`** : Laravel en crée une par élément, ce qui devient très lent sur un gros fichier. `FormatExport` décrit le schéma du contrat en PHP et parcourt le fichier une seule fois.
- **100 erreurs au plus** : un fichier truqué pourrait en produire des millions et saturer la mémoire.
- **Le nom d'un champ en trop n'est pas recopié** dans l'erreur : il vient du fichier, il peut contenir n'importe quoi.
- **`a_convertir` est sur le contenu, pas sur l'adresse** : `adresses` est partagée. Un membre a pu importer cette page alors qu'un autre la garde exprès chez un pair (M13), et celle-là ne doit jamais être convertie.
- **202 et non 201** (contrat) : les données sont là, mais la conversion des adresses se fera ensuite, en tâche de fond.
- **`ExportCompte`, `ImportCompte` et `FormatExport`** sont à part du contrôleur : ils se testent sans HTTP.

## Limites connues (mesurées le 1er décembre, en local)

| Marque-pages dans le fichier | Durée | Résultat |
|---|---|---|
| 2 000 | 1,3 s | 202 |
| 20 000 | 18 s | 202 |
| 60 000 (6,7 Mo) | 30 s | **500** : le temps maximal de PHP est dépassé |

- Au-delà d'environ 30 000 marque-pages, l'import échoue. Grâce à la transaction, **rien n'est importé à moitié** (vérifié dans la base). La solution serait de faire tout l'import en tâche de fond, ou d'écrire par paquets.
- PHP refuse de lui-même un corps plus gros que `post_max_size` (8 Mo par défaut). Pour accepter les 10 Mo du contrat, il faut `post_max_size=12M` dans le `php.ini`. Sinon, la réponse est quand même un 422 `ERR_INVALID_IMPORT`.

## Reste à faire

- **La conversion des adresses** : lire la page chez sa bibliothèque d'origine, puis la retrouver ici avec `chercher(texte, 'page')`, en tâche de fond. Elle a besoin du client réseau (issue #34).
- **`GET /api/v1/app/moi/import`** : l'avancement de cette conversion.

## Tests

`tests/Feature/Api/ExportImportTest.php`, dont un aller-retour avec toutes les sortes de données. Bruno : `Compte > Exporter mes données`, `Importer un export`.
