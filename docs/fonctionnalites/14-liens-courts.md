# 14 · Liens courts (issue #21 : V11, V12, règle 11)

## Ce qui est fait

| Route (`/api/v1/app…`) | Pour qui | Réponse |
|---|---|---|
| `POST /liens-courts` | tout le monde | 201 `{slug, cible, passage, visites, expire_le, cree_le}` |
| `GET /liens-courts/{slug}` | tout le monde | de quoi afficher la cible, et une visite de plus |
| `GET /moi/liens-courts` | un membre | les siens |
| `DELETE /moi/liens-courts/{slug}` | un membre | 204 |

À la création :

- **la cible** : `{type: "adresse", bibliotheque?, adresse}` (une page ou un livre) **ou** `{type: "collection", id}`. On peut viser une collection publique et non masquée, ou une des siennes ;
- **`passage`** (facultatif) : le texte à surligner, seulement avec une page, et il doit **vraiment figurer dans la page**. *Pour une page d'un pair, ce n'est pas encore vérifié* : il faut la lire chez lui (issue #34) ;
- **`expire_le`** (facultatif) : un membre choisit une date, ou aucune. Un visiteur choisit aussi, mais au plus 30 jours (`LIEN_VISITEUR_JOURS` dans le `.env`), et c'est ce qu'il a s'il ne choisit rien.

À l'ouverture :

- un **livre** s'ouvre sur sa page 1 (`adresse_a_ouvrir`), une **collection** est renvoyée entière, sans ses pages cachées ;
- ni l'auteur ni le nombre de visites : le lien est public ;
- inconnu, masqué, ou cible cachée : **la même réponse 404** `ERR_NOT_FOUND`. Expiré : **410** `ERR_SHORT_LINK_EXPIRED`.

**Qui peut ouvrir ?** (`LienCourt::estVisiblePar()`)

| Situation | Les autres | Son auteur |
|---|---|---|
| lien masqué par un administrateur (règle 14) | non | non |
| page qui contient un texte banni (règle 18) | non | oui |
| sa propre collection, masquée ou redevenue privée | non | oui |
| la collection d'**un autre**, redevenue privée ou masquée | non | non |

Le **slug** fait 8 symboles, sans `l`, `o`, `0` ni `1`, tirés par `random_int`.

## Pourquoi

- **Règle 11** : exactement une cible ; sans compte, une expiration. Le modèle le vérifie avant d'écrire, et des `CHECK` le vérifient en base.
- **Vérifier que le passage est dans la page** : sinon, la recherche `localiser` (F4) de l'application web ne trouverait rien à surligner. On garde le texte et pas sa position, que le navigateur recalcule.
- **La visibilité avant l'expiration** : un lien masqué **et** expiré répond 404. Un 410 révélerait qu'il a existé.
- **La collection privée d'un autre reste fermée** : avoir créé le lien quand elle était publique ne donne aucun droit sur elle.
- **`random_int`** (générateur cryptographique) : on ne devine pas les liens des autres. 32^8, c'est plus de mille milliards de slugs. Un slug déjà pris est refusé par l'index unique, et on en tire un autre.
- **Sans `l/1` ni `o/0`** : un lien se lit à l'oral ou sur un QR code imprimé.
- **`increment()`** : un seul `UPDATE … visites = visites + 1`. Deux ouvertures simultanées comptent pour deux, ce que « lire, ajouter 1, enregistrer » ne garantit pas.

Les textes bannis sont vérifiés à la création ([28](28-textes-bannis.md)), et les vieux liens expirés des visiteurs sont nettoyés chaque nuit ([31](31-entretien.md)).

## Tests

`tests/Feature/Api/LiensCourtsTest.php`. Bruno : dossier `Liens courts`.
