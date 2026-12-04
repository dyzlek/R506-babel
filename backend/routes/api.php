<?php

use App\Events\TestEvent;
use App\Http\Controllers\Api\AnnotationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BibliothequeController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CollectionPubliqueController;
use App\Http\Controllers\Api\CompteController;
use App\Http\Controllers\Api\ExportCompteController;
use App\Http\Controllers\Api\HasardController;
use App\Http\Controllers\Api\HistoriqueRechercheController;
use App\Http\Controllers\Api\IdentiteController;
use App\Http\Controllers\Api\InfosController;
use App\Http\Controllers\Api\LecturesController;
use App\Http\Controllers\Api\LienCourtController;
use App\Http\Controllers\Api\LirePageController;
use App\Http\Controllers\Api\MarquePageController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\PagesPopulairesController;
use App\Http\Controllers\Api\RechercheController;
use App\Http\Controllers\Api\RechercheReseauController;
use App\Http\Controllers\Api\SignalementController;
use App\Http\Controllers\Api\TextesBannisReseauController;
use App\Http\Controllers\Api\VoteController;
use App\Http\Middleware\PasDeCache;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Les 55 routes du contrat commun, plus la route d'essai du cours WebSocket (ws-test) (docs/contrat/openapi.yaml), sous /api/v1 (préfixe posé dans bootstrap/app.php).
| Pas de session ni de CSRF : un membre s'identifie par son jeton (Authorization: Bearer …).
|
| Deux portes :
| - /api/v1     : la porte RÉSEAU, pour les autres bibliothèques. Ouverte en lecture, sauf les textes bannis.
| - /api/v1/app : la porte APPLICATION, pour notre application web. Tout ce qui est sous /app/moi demande un membre.
|
| Qui a le droit : auth:sanctum et les Policies sont déclarés sur les contrôleurs (#[Middleware], #[Authorize]).
| Limites de débit : « throttle:nom » est défini dans AppServiceProvider ; « throttle:essais,minutes,préfixe »
| a son propre compteur grâce au préfixe.
| {adresse} n'a pas de motif : une adresse mal écrite doit arriver au contrôleur, qui répond avec les codes du contrat.
|
| Lire une ligne : Route::get('pages/{adresse}', PageController::class)->name('pages.show')
| - get / post / put / patch / delete : la méthode HTTP ;
| - 'pages/{adresse}' : le chemin, {adresse} est un morceau variable passé au contrôleur ;
| - PageController::class : le contrôleur appelé (une seule méthode __invoke), ou [Classe::class, 'methode'] ;
| - name : un nom pour retrouver la route (route('api.pages.show')), sans recopier son adresse.
| group(fn) : toutes les routes dans la fonction partagent le préfixe, le nom ou les middlewares posés avant.
| apiResource('collections', …) : les 5 routes classiques d'un coup (index, store, show, update, destroy).
| « php artisan route:list » affiche toutes les routes, avec leur méthode, leur nom et leur contrôleur.
*/
Route::name('api.')->group(function () {

    /* ========== Porte réseau (/api/v1) ========== */

    Route::middleware('throttle:api-publique')->group(function () {
        Route::get('identite', IdentiteController::class)->name('identite');                       // B6 : qui nous sommes
        Route::get('pages/{adresse}', PageController::class)->name('pages.show');                    // B1 : lire une page
        Route::post('lectures', LecturesController::class)->name('lectures');                        // B1 : jusqu'à 50 pages
        Route::post('recherches', [RechercheController::class, 'reseau'])->name('recherches');        // B2 : POST, un long texte ne tient pas dans une URL
        Route::get('collections', [CollectionPubliqueController::class, 'index'])->name('collections.index');    // B3
        Route::get('collections/{id}', [CollectionPubliqueController::class, 'show'])->name('collections.show'); // B3
        Route::get('pages-populaires', PagesPopulairesController::class)->name('pages-populaires');  // B4
        Route::get('textes-bannis', TextesBannisReseauController::class)->middleware(PasDeCache::class)->name('textes-bannis');     // B5 : jeton réseau
    });

    /* ========== Porte application (/api/v1/app) ========== */

    Route::prefix('app')->name('app.')->group(function () {

        // Comptes (V19, M1). Limites serrées : contre les mots de passe essayés à la chaîne et les inscriptions en masse.
        Route::controller(AuthController::class)->prefix('auth')->group(function () {
            Route::post('inscription', 'inscription')->middleware('throttle:20,1,inscription')->name('inscription');
            Route::post('connexion', 'connexion')->middleware('throttle:connexion')->name('connexion');
            Route::post('deconnexion', 'deconnexion')->name('deconnexion');

        });

        // Ouvert aux visiteurs ; un membre est reconnu s'il envoie son jeton.
        Route::middleware('throttle:api-publique')->group(function () {
            Route::get('infos', InfosController::class)->name('infos');                                // V19, V20, A8 : la configuration
            Route::get('hasard', HasardController::class)->middleware(PasDeCache::class)->name('hasard');                             // V9 (avant pages/{adresse})
            Route::get('pages/{adresse}', LirePageController::class)->name('pages.show');              // V1, V14
            Route::post('recherches', [RechercheController::class, 'application'])->name('recherches'); // V4 à V6, M8
            Route::get('liens-courts/{slug}', [LienCourtController::class, 'show'])->name('liens-courts.show'); // V12
            Route::get('recherches-reseau/{identifiant}', [RechercheReseauController::class, 'show'])->name('recherches-reseau.show'); // V15

            // A9, V13, V21 : le réseau. Pour un pair, notre serveur l'appelle et filtre sa réponse.
            Route::controller(BibliothequeController::class)->prefix('bibliotheques')->name('bibliotheques.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('{identifiant}/collections', 'collections')->name('collections');
                Route::get('{identifiant}/collections/{id}', 'collection')->name('collection');
                Route::get('{identifiant}/pages-populaires', 'pagesPopulaires')->name('pages-populaires');
            });
        });

        // Les actions sans compte qui écrivent ou font travailler le réseau : leur propre limite, plus serrée.
        Route::middleware('throttle:publications')->group(function () {
            Route::post('recherches-reseau', [RechercheReseauController::class, 'store'])->name('recherches-reseau.store'); // V15
            Route::post('liens-courts', [LienCourtController::class, 'store'])->name('liens-courts.store');               // V11
            Route::post('signalements', [SignalementController::class, 'store'])->name('signalements.store');            // V17
        });

        // M7 : PUT pose mon vote (idempotent), DELETE le retire.
        Route::put('pages/{adresse}/vote', [VoteController::class, 'update'])->name('pages.vote.update');
        Route::delete('pages/{adresse}/vote', [VoteController::class, 'destroy'])->name('pages.vote.destroy');

        // Cours WebSocket : route d'essai, hors contrat (voir HORS_CONTRAT dans tests/Feature/ContratTest.php).
        // Elle envoie TestEvent sur le channel privé du membre connecté, pour vérifier la chaîne de bout en bout :
        // file d'attente → Reverb → Echo côté Angular. Les paramètres de dispatch() sont ceux du constructeur.
        Route::post('ws-test', function (Request $request) {
            /** @var User $membre auth:sanctum garantit qu'il y en a un */
            $membre = $request->user();
            TestEvent::dispatch($membre, 'Hello depuis Laravel !');

            return response()->noContent();
        })->middleware(['auth:sanctum', 'throttle:publications'])->name('ws-test');

        // Mon compte : toujours « moi », l'identité vient du jeton, jamais d'un id dans l'URL.
        Route::prefix('moi')->name('moi.')->group(function () {
            Route::controller(CompteController::class)->group(function () {
                Route::get('/', 'show')->name('show');          // M1
                Route::patch('/', 'update')->name('update');    // M9
                Route::delete('/', 'destroy')->name('destroy'); // M10
            });

            Route::apiResource('marque-pages', MarquePageController::class)->except('show')
                ->parameters(['marque-pages' => 'marquePage']);                                          // M2, M3, M13
            Route::apiResource('annotations', AnnotationController::class)->except('show');            // M6
            Route::apiResource('collections', CollectionController::class);                            // M4, M5

            // Les pages d'une collection : POST en ajoute une, PUT remplace toute la liste, DELETE en retire une.
            Route::controller(CollectionController::class)->prefix('collections/{collection}/pages')->name('collections.pages.')->group(function () {
                Route::post('/', 'ajouterPage')->name('store');
                Route::put('/', 'rangerPages')->name('update');
                Route::delete('{position}', 'retirerPage')->name('destroy');
            });

            Route::get('liens-courts', [LienCourtController::class, 'index'])->name('liens-courts.index');           // V11
            Route::delete('liens-courts/{slug}', [LienCourtController::class, 'destroy'])->name('liens-courts.destroy');
            Route::get('signalements', [SignalementController::class, 'index'])->name('signalements.index');         // V18
            Route::get('votes', [VoteController::class, 'index'])->name('votes.index');                              // M7

            Route::controller(HistoriqueRechercheController::class)->prefix('recherches')->name('recherches.')->group(function () {
                Route::get('/', 'index')->name('index');                 // M8
                Route::delete('/', 'vider')->name('vider');
                Route::delete('{id}', 'destroy')->name('destroy');
            });

            Route::controller(ExportCompteController::class)->group(function () {
                Route::get('export', 'export')->middleware(PasDeCache::class)->name('export');          // M11
                Route::post('import', 'import')->name('import');         // M12
                Route::get('import', 'etatImport')->name('import.show');
            });
        });
    });
});
