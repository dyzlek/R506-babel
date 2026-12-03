# Lire le code quand on débute en PHP et en Laravel

Les commentaires du code expliquent **ce que fait chaque fichier et pourquoi**. Les mots de PHP et de Laravel qui reviennent partout sont expliqués une fois ici, pour ne pas les répéter dans chaque fichier.

## Le PHP qu'on croise partout

| Ce qu'on lit | Ce que ça veut dire |
|---|---|
| `<?php` | Début du code PHP. Tout fichier du serveur commence par là. |
| `namespace App\Babel;` | Le « dossier logique » de la classe. `App\` correspond au dossier `app/` : `App\Babel\Validateur` est dans `app/Babel/Validateur.php`. |
| `use App\Models\User;` | Permet d'écrire `User` au lieu du nom complet `App\Models\User` plus bas dans le fichier. N'exécute rien. |
| `class Validateur { … }` | Un modèle d'objet : des données (propriétés) et des actions (méthodes). |
| `final class` | Personne ne peut créer une classe qui en hérite. On l'utilise quand l'héritage n'a pas de sens. |
| `readonly` | La valeur ne peut plus changer après sa création. `final readonly class` : un objet entièrement figé, qui sert juste à transporter des valeurs. |
| `public` / `private` / `protected` | Qui peut utiliser la propriété ou la méthode : tout le monde, seulement la classe elle-même, ou la classe et ses héritières. |
| `public function __construct(private readonly Moteur $moteur) {}` | Le constructeur, appelé quand l'objet est créé. Écrire `private readonly` devant un paramètre crée en même temps la propriété `$this->moteur` (« promotion de propriété »). |
| `$this->moteur` | « Le moteur de cet objet-ci ». `$this` est l'objet en cours. |
| `Classe::methode()` / `Classe::CONSTANTE` | Appel d'une méthode **statique** (qui n'a pas besoin d'objet) ou lecture d'une constante de classe. |
| `self::` / `static::` | La classe elle-même, depuis l'intérieur de la classe. |
| `const PAGES = 410;` | Une constante : une valeur fixe, avec un nom. |
| `string`, `int`, `bool`, `array`, `?string` | Les types. Le `?` devant veut dire « ou `null` » (pas de valeur). |
| `: string` après une fonction | Le type de ce que la fonction renvoie. `: void` = elle ne renvoie rien. `: never` = elle ne revient jamais (elle lance toujours une exception). |
| `fn ($x) => $x * 2` | Une fonction courte, écrite sur place (fonction fléchée). |
| `function () use ($a) { … }` | Une fonction anonyme qui garde accès à la variable `$a`. |
| `$a ?? 'défaut'` | `$a` s'il existe et n'est pas `null`, sinon `'défaut'`. |
| `$objet?->methode()` | Appelle la méthode seulement si `$objet` n'est pas `null` (sinon le résultat est `null`). |
| `match ($x) { 'a' => 1, default => 2 }` | Un `switch` plus strict, qui renvoie une valeur. |
| `[...]` | Un tableau (liste ou dictionnaire). `['nom' => 'Babel']` : la clé `nom` vaut `'Babel'`. |
| `...$liste` | « Déplie » une liste en plusieurs arguments. |
| `User::class` | Le nom complet de la classe, sous forme de texte (`'App\Models\User'`). |
| `throw new Exception(…)` | Lance une erreur. Elle remonte jusqu'à ce que quelqu'un l'attrape (`try { … } catch (…) { … }`). |
| `#[Fillable([...])]` | Un **attribut** : une étiquette posée sur une classe ou une méthode, que Laravel lit pour savoir comment la traiter. |
| `/** … */` avec `@param`, `@return`, `@var` | Un docblock : un commentaire que l'éditeur et PHPStan lisent pour connaître les types précis (par exemple `list<string>` : une liste de textes). |
| `enum Role: string { case Admin = 'admin'; }` | Une liste fermée de valeurs possibles, chacune avec sa valeur en base. |
| `trait` + `use NomDuTrait;` dans une classe | Un morceau de code (méthodes) copié dans plusieurs classes. |
| `interface` + `implements` | Une promesse : la classe s'engage à avoir certaines méthodes. |

## Les mots de Laravel

| Mot | Ce que c'est | Où le voir |
|---|---|---|
| **Route** | Associe une adresse (`GET /api/v1/pages/{adresse}`) à du code. | `routes/api.php` |
| **Contrôleur** | La classe qui reçoit la requête, appelle le métier et renvoie la réponse. | `app/Http/Controllers/` |
| **Middleware** | Un filtre qui passe avant (ou après) le contrôleur : vérifier un jeton, limiter le débit… | `app/Http/Middleware/`, `bootstrap/app.php` |
| **FormRequest** | Une classe qui valide les données reçues. Si elles sont fausses, Laravel répond 422 tout seul, le contrôleur n'est même pas appelé. | `app/Http/Requests/` |
| **API Resource** | Une classe qui transforme un objet en JSON, dans la forme exacte du contrat. | `app/Http/Resources/` |
| **Modèle Eloquent** | Une classe liée à une table. Une ligne de la table = un objet. `User::query()->where(…)->first()` = un `SELECT`. | `app/Models/` |
| **Relation** | `hasMany`, `belongsTo`, `belongsToMany` : les liens entre tables (clés étrangères). | `app/Models/` |
| **Migration** | Un fichier qui crée ou modifie une table. `php artisan migrate` les exécute dans l'ordre. | `database/migrations/` |
| **Factory / Seeder** | Fabriquent des fausses données pour les tests et la démonstration. | `database/factories/`, `database/seeders/` |
| **Policy** | Dit si un membre a le droit d'agir sur une ressource (autorisation). | `app/Policies/` |
| **Conteneur de services** | Laravel fabrique les objets à notre place : il lit les types du constructeur et fournit ce qu'il faut (« injection de dépendances »). D'où : jamais `new Moteur()`, on le demande en paramètre. | partout |
| **Façade** | Un raccourci statique vers un service : `Cache::get()`, `Http::get()`, `DB::table()`. | partout |
| **`config('…')`** | Lit un réglage de `config/`. `env('…')` ne s'utilise que dans `config/`. | `config/` |
| **Tâche (Job) et file d'attente** | Un travail mis de côté et exécuté plus tard par `php artisan queue:work`, pour ne pas faire attendre la requête. | `app/Jobs/` |
| **Événement diffusé (broadcast)** | Un message envoyé en temps réel au navigateur par Reverb (WebSocket). | `app/Events/` |
| **Commande Artisan** | Une commande `php artisan …` écrite par nous. | `app/Console/Commands/` |
| **Planificateur** | Lance des commandes à intervalle régulier (`php artisan schedule:work`). | `routes/console.php` |
| **Sanctum** | Le paquet qui gère les jetons (`Authorization: Bearer …`). | `config/sanctum.php` |
| **Filament** | Le paquet qui fabrique le back-office `/admin`. | `app/Filament/` |
| **Pest** | L'outil de tests. `it('…', function () { … })` = un test ; `expect($x)->toBe(3)` = une vérification. | `tests/` |

## Les mots du projet

| Mot | Sens |
|---|---|
| **Contrat** | `docs/contrat/openapi.yaml` : les routes, champs, statuts et codes d'erreur communs aux dix bibliothèques. |
| **Pair** | Une autre bibliothèque du réseau. |
| **Porte réseau / porte application** | `/api/v1/…` (pour les pairs) et `/api/v1/app/…` (pour notre front Angular). |
| **F1 à F8** | Les huit fonctions du cahier des charges : F1 lire, F2 chercher, F3 normaliser, F4 localiser, F5 valider, F6 voisine, F7 au hasard, F8 empreinte. |
| **V…, M…, A…, B…** | Les numéros des besoins du cahier des charges (visiteur, membre, administrateur, bibliothèque). |
| **Adresse** | `<hexagone>-w<mur>-s<étagère>-v<volume>:<page>`. Sans `:<page>`, c'est un livre. |
| **Empreinte** | Un résumé de 64 caractères (SHA-256). Celle d'une adresse sert à l'unicité en base ; celle de la clé du moteur se publie à la place de la clé. |
