# 16 · Collections (issue #19 : M4, M5, M13, règle 8)

## Ce qui est fait

Sous `/api/v1/app/moi/collections`, pour le membre connecté :

| Route | Rôle |
|---|---|
| `GET`, `POST`, `GET /{id}`, `PATCH /{id}`, `DELETE /{id}` | gérer ses collections ; privée par défaut |
| `POST /{id}/pages` (`position` facultative) | ranger une page : à la fin, ou à une position, en décalant les suivantes |
| `PUT /{id}/pages` | la **liste complète** dans le nouvel ordre remplace l'ancienne (500 pages au plus, liste vide permise) |
| `DELETE /{id}/pages/{position}` | retirer une page ; les suivantes remontent d'un rang |

Les trois routes des pages renvoient la collection entière. Nom ≤ 100, description ≤ 1 000.

- **Toutes** les adresses passent F5 **avant** d'écrire. L'erreur dit laquelle : `pages[1].adresse`.
- Chaque page dit si elle est `masquee` (elle contient un texte banni : le public ne la voit pas, son auteur si) et si elle est `a_convertir`.
- **`Collection::ranger()`** fait toutes les modifications d'ordre : il lit la liste, la change, réécrit toutes les lignes numérotées de 1 à n, dans une transaction.

## Pourquoi

- **Règle 8** : la clé est `(collection_id, position)`. Un texte découpé sur plusieurs pages se relit dans l'ordre, et une même page peut revenir deux fois.
- **Une seule méthode pour tout réordonner** : décaler les positions une par une heurterait la clé unique en cours de route (deux pages à la position 3). Réécrire la liste entière évite ce problème, et 500 lignes au plus, c'est peu.
- **Une position impossible est refusée** (422) au lieu d'être corrigée : l'application web s'est trompée, il vaut mieux qu'elle le sache.
- **Transaction** : deux ajouts simultanés ne prennent pas la même position.
- **Ranger modifie la collection** (`touch()`) : elle remonte en tête des listes, triées par date de modification.
- **Réordonner garde `a_convertir`** : une page importée le reste si on la déplace.
- **404 sur celle d'un autre, même publique**, et même pour l'admin : ici, on gère **ses** collections. L'admin modère par la file des signalements (masquer), il ne modifie pas. Les collections des autres se lisent en public ([23](23-collections-publiques-votes-populaires.md)).
- **`whenLoaded` / `whenCounted`** : la Resource ne lance jamais de requête cachée. C'est au contrôleur de charger.

## Tests

`tests/Feature/Api/CollectionsTest.php`, dont le N+1. Bruno : dossier `Collections`.
