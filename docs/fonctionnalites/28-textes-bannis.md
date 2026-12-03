# 28 · Textes bannis (issue #35 : A5, A6, A7, B5, règles 16 à 18)

## Ce qui est fait (tout ce qui ne dépend que de nous)

Le travail est dans **`App\Babel\Moderation`** :

| Méthode | Rôle |
|---|---|
| `declarer($texte, $motif)` | **A5** : normalise (F3), refuse un texte vide ou de plus de 3 200 caractères, réutilise le texte s'il existe déjà (même empreinte), origine = notre bibliothèque, puis `appliquer()` |
| `appliquer($banni)` | statut `applique`. **Étape 1** : `chercher` en modes `exact` et `bruit`, marque les adresses obtenues si elles sont enregistrées. **Étape 2** : lance la tâche `ReverifierPublications` |
| `rejeter($banni)` | **A5 lever** (texte d'ici) ou **A7 rejeter** (texte proposé). Statut `rejete`, retire ses marques, revérifie ces pages contre les autres textes (**étape 5**) |
| `texteBanniDans($adresse)` | lit la page (les **410** pages pour un livre, **étape 4**) et cherche chaque texte appliqué dedans |
| `verifier($adresse)` | pose ou retire la marque `texte_banni_id` |
| `apercu($banni)` | **A7** : combien de nos pages publiées seraient touchées, sans rien écrire |

**Étape 3, au moment de publier** : les contrôleurs appellent `verifier()` :

- annotation créée ou modifiée en **publique** ;
- page ajoutée à une collection **publique**, liste rangée, ou collection qui **devient** publique ;
- **lien court** vers une page ou un livre.

**Ce qu'une marque cache** (règle 18) : les annotations de la page, la page dans une collection publique (le reste de la collection reste visible) et dans les pages populaires, et les liens courts qui y mènent (404, comme un lien inconnu). **La page elle-même reste lisible.** L'auteur d'un de ces contenus le voit encore, marqué `masquee` pour une annotation ou une page de collection, et peut ouvrir son lien court.

**Tâche de fond** `App\Jobs\ReverifierPublications` : relit toutes les pages désignées par ce qui est publié. Elle est lancée à chaque application et **chaque nuit** (`routes/console.php`, `Schedule::job(...)->daily()`).

**Back-office** (`/admin/textes-bannis`) : déclarer (formulaire texte + motif), appliquer, lever ou rejeter, filtre par statut, badge du nombre de propositions en attente. Avant d'appliquer, la confirmation affiche l'aperçu (A7, étape 4 de la modération en réseau).

**A6 · B5** : `GET /api/v1/textes-bannis`, la seule route de la porte réseau qui exige le **jeton réseau** (`Authorization: Bearer …`, middleware `ExigerJetonReseau`). Elle renvoie `{elements: […]}` avec nos textes **d'origine locale et appliqués**, en `Cache-Control: no-store` **exactement** (le contrat fixe cette valeur) : le middleware `PasDeCache` l'envoie telle quelle, alors que `->header('Cache-Control', 'no-store')` donnerait `no-store, private` (Symfony complète tout `Cache-Control` qui ne dit ni `public` ni `private`). Un pair qui compare nos en-têtes au contrat refuserait la seconde. Le même middleware sert à la page au hasard, à l'export et au retour de GitHub ; `tests/ContratApi.php` compare désormais la valeur exacte. Sans le bon jeton : 401 `ERR_INVALID_NETWORK_TOKEN` et `WWW-Authenticate: Bearer`. Le jeton d'un membre, même administrateur, ne suffit pas (un test le vérifie).

## Pourquoi

- **On masque ce qui est publié, jamais une page.** Un texte figure dans un nombre astronomique de pages : on vérifie celles que quelqu'un a désignées. C'est la méthode du CDC, étape par étape.
- **Le texte est stocké en clair, normalisé** (règle 16) : une empreinte seule ne permettrait pas de le chercher. L'empreinte sert à éviter les doublons.
- **Rejeter ne supprime rien** : on garde la trace de la décision (statut, `decide_le`).
- **Une tâche en file d'attente** (`ShouldQueue`) : relire des centaines de pages prend du temps, l'admin n'attend pas. `ShouldBeUnique` : dix décisions de suite ne lancent pas dix relectures en même temps. Le moteur est injecté dans `handle()` (jamais dans le constructeur : il refuse d'être sérialisé).
- **Le jeton réseau** : commun aux dix bibliothèques, dans le `.env` (`BABEL_JETON_RESEAU`), jamais dans le dépôt ni en base. Ce n'est pas un jeton Sanctum : il ne désigne personne, il prouve qu'on fait partie du réseau.
- **`hash_equals`** pour comparer le jeton : comparaison en temps constant. Avec `===`, le temps de réponse trahirait combien de caractères du début sont justes.
- **Jeton non configuré = personne n'entre** : on ne compare jamais avec une chaîne vide.
- **On ne republie pas un texte venu d'ailleurs** (règle 17) : chaque bibliothèque ne publie que ses propres décisions.
- **Le texte d'une annotation n'est pas vérifié** (CDC) : il se signale (V17).

## Relever les textes bannis des pairs (A7 · B5 côté client, 2 décembre)

`App\Reseau\ReleveTextesBannis`, commande `reseau:relever-textes-bannis`, **toutes les 15 minutes** (un bannissement change rarement).

- Pour chaque pair interrogeable (vu dans l'annuaire depuis moins de 15 minutes, pas hors ligne : `Bibliotheque::estInterrogeable()`, le même critère que la recherche réseau), `GET /textes-bannis` avec le **jeton réseau**, par `ClientPair` (2 s, réponse comparée au contrat, échecs comptés).
- Chaque texte nouveau est rangé en **`propose`**, avec le pair comme origine et son motif. **Rien n'est appliqué tout seul** : l'administrateur décide dans `/admin/textes-bannis` (A7, avec l'aperçu). Chaque bibliothèque reste maître de sa modération.
- **Un texte déjà connu n'est pas repris** (empreinte unique, règle 16) : déclaré ici, relevé chez un autre pair, appliqué ou **rejeté**. Une décision déjà prise n'est pas remise en cause.
- **On ne fait pas confiance au pair** : l'empreinte est recalculée ; si elle ne correspond pas au texte, l'élément est ignoré.
- **Un bannissement levé chez le pair** disparaît de sa liste : une proposition encore en attente venue de lui est retirée. Ce qu'on a déjà décidé ici reste.
- **Un pair qui refuse notre jeton** (401 dans les formes du contrat) va bien : ce n'est pas compté comme un échec, sinon un jeton mal recopié mettrait tout le réseau « hors ligne » chez nous.
- Sans `BABEL_JETON_RESEAU`, la commande n'appelle personne.

Tests : `tests/Feature/ReleveTextesBannisTest.php` (7 tests, pairs simulés avec `Http::fake()`).

## Fait ensuite

- **Pages d'une autre bibliothèque** : lues chez elle et vérifiées à la publication (#34, [fiche 32](32-reseau.md)). Le passage nocturne ne relit encore que nos pages.
- **V21** : collections et pages populaires des pairs filtrées par nos textes bannis avant l'affichage (#36).

## Tests

`tests/Feature/ModerationTest.php` : déclarer, doublon, tâche de fond, lever, les trois cas de publication (annotation, lien vers une page ou un livre, collection), la route à jeton (sans, faux, non configuré, contenu), le back-office (déclarer, appliquer une proposition, aperçu).
