# 15 · Signalements (issue #22 : V17, V18, règles 13 à 15)

## Ce qui est fait

- `POST /api/v1/app/signalements` (tout le monde) : `cible {type, id}` et un `motif` de 500 caractères au plus. Le type est `annotation`, `collection` ou `lien_court` ; pour un lien court, `id` est son **slug**.
- Réponse : `{id, cible, motif, statut, cree_le}`. **201**, ou **200 avec son premier signalement** si ce membre avait déjà signalé ce contenu.
- Seul un **contenu visible par un visiteur** se signale. Privé, masqué, sur une page cachée ou inconnu : la même réponse 404, champ `id`.
- `GET /api/v1/app/moi/signalements` (membre) : les miens, avec leur `statut`.
- Auteur = le membre reconnu par son jeton, ou personne pour un visiteur (règle 13).
- Le trait `App\Models\Concerns\Signalable` est sur Annotation, Collection et LienCourt : `signalements()` et `signalementDe($membre)`.
- Le traitement par l'administrateur est la file A4 ([20](20-file-des-signalements.md)).

## Pourquoi

- **On ne signale jamais une page** (décision du CDC) : la page existe forcément, il n'y a rien à retirer. On modère ce qui est publié.
- **V18 se fait dans l'application web** (contrat) : elle lit « mes signalements » et retire ces contenus de l'affichage. Le serveur ne filtre donc plus les annotations ni les collections, et n'empêche plus d'ouvrir un lien court qu'on a signalé. Un visiteur garde sa liste dans son navigateur : le serveur ne sait pas qui il est.
- **200 et pas 409 au deuxième signalement** (contrat) : le membre voulait que ce contenu soit signalé, il l'est. Ce n'est pas une erreur. Deux visiteurs comptent chacun : rien ne dit que c'est la même personne.
- **Trois vraies clés étrangères** plutôt qu'une cible en texte libre : la base vérifie que le contenu existe, et la cascade efface les signalements quand il est supprimé (règle 13).
- **Pas de nouvelle table pour V18** (règle 15) : « ce que j'ai signalé » se déduit de `signalements.auteur_id`.
- **Ne pas révéler l'existence** d'un contenu privé : la même réponse que pour un contenu inconnu. Un test compare les deux.
- Limite de débit : le quota « publications », partagé avec la création de liens courts ([22](22-limite-de-debit.md)).

## Tests

`tests/Feature/Api/SignalementsTest.php`. Bruno : dossier `Signalements`.
