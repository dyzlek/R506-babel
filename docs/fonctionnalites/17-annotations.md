# 17 · Annotations (issue #20 : M6, V14, règle 9)

## Ce qui est fait

Sous `/api/v1/app/moi/annotations`, pour le membre connecté : `GET`, `POST`, `PATCH /{id}`, `DELETE /{id}`.

Réponse : `{id, bibliotheque, adresse, contenu, est_publique, masquee, a_convertir, auteur: {pseudo}, est_a_moi, cree_le, maj_le}`.

- `AnnoterRequest` : `contenu` de 1 à 2 000 caractères ; `est_publique` **obligatoire**, un vrai booléen JSON ; `bibliotheque` facultative (M13).
- On annote une page, jamais un livre. Plusieurs annotations sur la même page sont permises.
- Réécrire une annotation masquée **ne la démasque pas**.
- **V14** : les annotations d'une page arrivent **avec la page** (`annotations` dans `GET /api/v1/app/pages/{adresse}`, [05](05-lire-une-page.md)), les plus récentes d'abord. La portée `Annotation::visiblesPour($lecteur)` décide :
  - pour tout le monde, les annotations publiques, non masquées, sur une page sans texte banni ;
  - en plus, pour un membre, **toutes les siennes**, même privées ou masquées (`masquee` le lui dit).

## Pourquoi

- **`est_publique` obligatoire** : publier est un choix, on ne le fait pas à la place du membre. Une valeur par défaut « publique » publierait sans le vouloir, et « privée » laisserait croire au membre qu'il a publié.
- **Le pseudo, jamais l'email ni le numéro de l'auteur** : on ne publie pas de donnée personnelle. `est_a_moi` suffit à l'application web pour afficher les boutons « modifier » et « supprimer ». La protection, elle, reste sur le serveur.
- **Une seule définition de « visible »** (`visiblesPour`), pour l'affichage comme pour les signalements : elles ne peuvent pas se contredire.
- **Lecture sans rien écrire** : une page jamais annotée donne une liste vide, sans créer de ligne dans `adresses`.
- **Démasquer** est une décision de l'administrateur (A4), pas de l'auteur.
- Le texte d'une annotation n'est **pas vérifié** contre les textes bannis (CDC) : il se signale (V17).

## Tests

`tests/Feature/Api/AnnotationsTest.php`, dont le N+1. Bruno : dossier `Annotations`.
