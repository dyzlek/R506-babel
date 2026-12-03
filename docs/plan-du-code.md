# Plan du code

Où trouver quoi dans `backend/`, et le chemin d'une requête de bout en bout. Le détail de chaque fonctionnalité est dans les [fiches](fonctionnalites/README.md) ; ce qui est à côté du contrat, dans [`ecarts-au-contrat.md`](ecarts-au-contrat.md).

Tous les chemins partent de `backend/`.

## Les dossiers de `app/`

| Dossier | Ce qu'il contient |
|---|---|
| `Babel/` | Le métier de la bibliothèque, sans HTTP : F3 `Normaliseur`, F5 `Validateur`, F7 `Hasard`, `Designation` (une adresse + sa bibliothèque), `Moderation`, export et import, `Contrat` (les limites du contrat en constantes). |
| `Reseau/` | Tout ce qui parle aux autres bibliothèques : `ClientPair` (le seul qui les appelle), `Annuaire`, `ControlePairs`, `RechercheReseau`, `LecteurPages`, `ReleveTextesBannis`, `SchemasDuContrat`. |
| `Http/Controllers/Api/` | Un contrôleur par ressource de l'API. Ils valident (FormRequest), délèguent au métier et répondent par une Resource. |
| `Http/Requests/` | La validation de chaque requête (FormRequest). |
| `Http/Resources/` | La forme JSON de chaque réponse, telle que le contrat la décrit. |
| `Http/Middleware/` | `ExigerJetonReseau` : la seule route qui demande le jeton réseau. |
| `Models/` | Les 14 tables du modèle de données (Eloquent), leurs relations et leurs règles. |
| `Policies/` | Qui a le droit : seul l'auteur touche à ses contenus (404 sinon). |
| `Exceptions/` | `ErreurApi` : toute erreur au format du contrat (`{ "erreurs": [...] }`). |
| `Jobs/`, `Events/`, `Listeners/` | Les tâches de fond (un pair interrogé, la revérification de nuit), les événements temps réel (Reverb), la date de dernière connexion. |
| `Filament/` | Le back-office `/admin` : comptes, signalements, textes bannis, réseau, réglages, statistiques. |
| `Console/Commands/` | Les commandes : annonce à l'annuaire, contrôle des pairs, relevé des textes bannis, nettoyage, `babel:preparer`. |

Le point d'entrée : `routes/api.php` (les 55 routes), `routes/web.php` (accueil, connexion GitHub), `routes/console.php` (la planification), `bootstrap/app.php` (middlewares et traduction des erreurs), `app/Providers/AppServiceProvider.php` (limites de débit, garde-fous Eloquent).

## Trois requêtes de bout en bout

### Lire une page : `GET /api/v1/pages/{adresse}` (porte réseau, B1)

1. `routes/api.php` : groupe `throttle:api-publique` (quota par IP), route vers `PageController`.
2. `Designation::exigerUnePage()` appelle F5 (`Validateur::validerPage()`). Adresse mal écrite : `ErreurApi`, 422 ; bien écrite mais au-delà de la dernière page : 404.
3. Le moteur, injecté par le conteneur (jamais `new Moteur()`), calcule le texte : `Moteur::lire()`. Rien n'est lu en base, aucun texte n'y est rangé.
4. `ActiviteJour::compter('pages_lues')` : un compteur par jour, jamais une ligne par lecture.
5. `PageResource` met la réponse dans la forme du contrat.

### Créer une collection : `POST /api/v1/app/moi/collections` (membre, M4)

1. `routes/api.php` : `apiResource('collections')` sous `/app/moi`.
2. `CollectionController` porte `#[Middleware('auth:sanctum')]` : sans jeton Bearer valide, 401.
3. `CreerCollectionRequest` valide le nom, la description et `est_publique` (limites de `Contrat`). Une erreur : 422, une entrée par champ.
4. `#[CurrentUser] User $membre` : le membre vient du jeton, jamais d'un identifiant envoyé par le client.
5. `$membre->collections()->create(...)`, puis `CollectionResource`, 201.
6. Pour lire, modifier ou supprimer ensuite, `#[Authorize]` interroge `CollectionPolicy` : la collection d'un autre répond 404, comme si elle n'existait pas.

### Chercher sur le réseau : `POST /api/v1/app/recherches-reseau` (V15)

1. `RechercheReseauController` appelle `RechercheReseau::lancer()`, qui cherche d'abord chez nous (`RechercheLocale`).
2. Une tâche `InterrogerPair` par pair interrogeable part dans la file, puis la réponse 202 revient tout de suite, sans attendre les pairs.
3. Chaque tâche appelle le pair par `ClientPair` (2 s au plus, réponse comparée au contrat, hors ligne au 3e échec, 429 compté à part).
4. `RechercheReseau::ajouter()` range le résultat dans le cache sous un verrou, puis publie `ResultatRechercheReseau` sur le canal `recherche-reseau.{identifiant}` (Reverb). Le dernier résultat publie `RechercheReseauTerminee`.
5. Sans WebSocket, l'application relit l'état par `GET /api/v1/app/recherches-reseau/{identifiant}`.

## Les fichiers par thème

### HTTP, REST et contrat

- `app/Exceptions/ErreurApi.php` : le format des erreurs, les 21 codes et leurs statuts.
- `app/Http/Controllers/Api/CollectionController.php` : un contrôleur complet.
- `app/Http/Requests/CreerCollectionRequest.php`, `ListeRequest.php` : une FormRequest, et la pagination commune.
- `app/Http/Resources/CollectionResource.php`, `LotResource.php` : une Resource, et les listes par lots.
- `app/Babel/Contrat.php` : les nombres du contrat, au même endroit.

### Le moteur et l'architecture Babel

- `app/Babel/Validateur.php` : F5, avec GMP pour le dernier hexagone (3 004 chiffres en base 36).
- `app/Babel/Normaliseur.php` : F3, les cinq étapes (intl pour les accents).
- `app/Babel/Hasard.php` : F7, un tirage uniforme parmi 29^3200 pages.
- `app/Babel/Designation.php` : ce qu'une requête désigne, toujours vérifié dans le même ordre.
- `app/Babel/IdentiteLocale.php` : l'identité publiée, avec l'empreinte de la clé, jamais la clé.

### Laravel et données

- `app/Models/Adresse.php` : `enregistrer()`, l'empreinte SHA-256 et l'unicité `(bibliotheque_id, empreinte)`.
- `app/Models/User.php` : `isAdmin()`, les jetons Sanctum, `#[Fillable]`.
- `app/Models/Collection.php` : le pivot ordonné `collection_pages` (règle 8).
- `app/Models/Bibliotheque.php` : la ligne locale, les scopes `connues` et `pairs`.
- `database/migrations/` : les migrations, écrites à la main ; `database/seeders/DatabaseSeeder.php` : les données de démonstration.
- La correspondance avec le modèle de données : [`correspondance-mld.md`](correspondance-mld.md).

### Authentification et sécurité

- `app/Http/Controllers/Api/AuthController.php` : inscription, connexion, déconnexion par jeton.
- `app/Auth/VerifierIdentifiants.php` : `Hash::check`, la même réponse pour un email inconnu ou un mauvais mot de passe.
- `app/Policies/CollectionPolicy.php` : l'autorisation, en 404.
- `app/Http/Controllers/Auth/GithubController.php` : OAuth avec `state`, rapprochement par `github_id`, jeton dans le fragment.
- `app/Http/Middleware/ExigerJetonReseau.php` : le jeton réseau, comparé avec `hash_equals`.

### Réseau et temps réel

- `app/Reseau/ClientPair.php`, `RechercheReseau.php` : voir le troisième chemin ci-dessus.
- `app/Jobs/InterrogerPair.php`, `app/Events/ResultatRechercheReseau.php` : la tâche et l'événement.
- `app/Reseau/Annuaire.php` : l'annonce toutes les 5 minutes, et la liste des pairs.
- `app/Reseau/ReleveTextesBannis.php` : les textes bannis des pairs, proposés à l'administrateur.

### Modération et back-office

- `app/Babel/Moderation.php` : déclarer, appliquer, rejeter un texte banni ; on marque l'adresse, on ne masque jamais une page.
- `app/Providers/Filament/AdminPanelProvider.php` : le panneau `/admin` (session et CSRF, à l'inverse de l'API).
- `app/Filament/Resources/` : comptes, signalements, textes bannis, bibliothèques.

### Tests et CI

- `tests/TestCase.php` et `tests/ContratApi.php` : chaque réponse des tests est comparée au contrat, et aucun appel réseau réel n'est permis.
- `tests/Feature/ContratTest.php` : les 55 routes du contrat, et aucune en dehors.
- `tests/Feature/Api/CollectionsTest.php`, `ReseauTest.php` : un test d'API type, et les pairs simulés avec `Http::fake()`.
- `tests/Unit/` : F3, F5 et F7 testés seuls.
- `tests/ArchitectureTest.php` : les règles du projet vérifiées sur tout le code (Pest `arch`) : pas de fonction de débogage, le preset sécurité de PHP, `env()` jamais dans `app/`, seul `App\Reseau` appelle les pairs, le métier et les modèles sans HTTP, contrôleurs, FormRequest, Resources et modèles bien rangés.
- `.github/workflows/tests.yml` (à la racine du dépôt) : Pint, PHPStan (niveau 7) et Pest à chaque pull request.
