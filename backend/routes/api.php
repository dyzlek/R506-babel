<?php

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
use Illuminate\Support\Facades\Route;

/*
| Les routes du contrat d'API commun (docs/contrat/openapi.yaml). Préfixe /api/v1, posé dans
| bootstrap/app.php : sans session ni CSRF, un membre s'identifie par son jeton (Authorization: Bearer …).
|
| Deux portes :
| - /api/v1      : la porte réseau, pour les autres bibliothèques et la plateforme. Ouverte en lecture,
|                  sauf les textes bannis (jeton réseau) ;
| - /api/v1/app  : la porte application, pour notre application web. Tout ce qui est sous /app/moi
|                  demande un membre connecté.
|
| auth:sanctum et les Policies sont déclarés sur les contrôleurs (#[Middleware], #[Authorize]).
| Les noms sont préfixés « api. » pour ne pas entrer en collision avec ceux de routes/web.php.
|
| Limites de débit. « throttle:nom » est une limite nommée (AppServiceProvider) ; « throttle:essais,minutes,préfixe »
| compte à part grâce à son préfixe (sans lui, ces routes partageraient un seul compteur par adresse IP).
|
| Un paramètre {adresse} n'a pas de motif (->where) : une adresse mal écrite doit arriver jusqu'au
| contrôleur, qui répond avec les codes du contrat. Elle ne contient jamais de « / », donc tout passe.
*/
Route::name('api.')->group(function () {
    /* ---------- Porte réseau ---------- */

    Route::middleware('throttle:api-publique')->group(function () {
        // B6 : qui nous sommes. La plateforme la lit pour vérifier notre présence.
        Route::get('identite', IdentiteController::class)->name('identite');

        // B1 : lire une page. B2 : chercher un texte (POST : 3 200 caractères ne tiennent pas dans une URL).
        Route::get('pages/{adresse}', PageController::class)->name('pages.show');
        Route::post('recherches', [RechercheController::class, 'reseau'])->name('recherches');
        // B1 : jusqu'à 50 pages en un appel (un pair vérifie nos pages contre ses textes bannis, convertit un import).
        Route::post('lectures', LecturesController::class)->name('lectures');

        // B3 : collections publiques. B4 : pages populaires.
        Route::get('collections', [CollectionPubliqueController::class, 'index'])->name('collections.index');
        Route::get('collections/{id}', [CollectionPubliqueController::class, 'show'])->name('collections.show');
        Route::get('pages-populaires', PagesPopulairesController::class)->name('pages-populaires');

        // B5 · A6 : nos textes bannis, avec le jeton réseau.
        Route::get('textes-bannis', TextesBannisReseauController::class)->name('textes-bannis');
    });

    /* ---------- Porte application ---------- */

    Route::prefix('app')->name('app.')->group(function () {
        // V19, M1 : contre les essais de mots de passe à la chaîne et les inscriptions en masse.
        Route::post('auth/inscription', [AuthController::class, 'inscription'])->middleware('throttle:20,1,inscription')->name('inscription');
        Route::post('auth/connexion', [AuthController::class, 'connexion'])->middleware('throttle:connexion')->name('connexion');
        Route::post('auth/deconnexion', [AuthController::class, 'deconnexion'])->name('deconnexion');
        // Hors contrat : la connexion GitHub de notre bibliothèque (code à usage unique contre un jeton).
        Route::post('auth/github', [AuthController::class, 'github'])->middleware('throttle:connexion')->name('github');

        // Ouvert aux visiteurs ; un membre est reconnu s'il envoie son jeton.
        Route::middleware('throttle:api-publique')->group(function () {
            // V19, V20, A8 : la configuration, lue par l'application web au démarrage.
            Route::get('infos', InfosController::class)->name('infos');

            // A9 (vue publique), V13, V21 : le réseau. Pour un pair, notre serveur l'appelle et filtre sa réponse.
            Route::get('bibliotheques', [BibliothequeController::class, 'index'])->name('bibliotheques.index');
            Route::get('bibliotheques/{identifiant}/collections', [BibliothequeController::class, 'collections'])->name('bibliotheques.collections');
            Route::get('bibliotheques/{identifiant}/collections/{id}', [BibliothequeController::class, 'collection'])->name('bibliotheques.collection');
            Route::get('bibliotheques/{identifiant}/pages-populaires', [BibliothequeController::class, 'pagesPopulaires'])->name('bibliotheques.pages-populaires');

            // V15 : l'état d'une recherche réseau (sans temps réel, ou pour rattraper un événement manqué).
            Route::get('recherches-reseau/{identifiant}', [RechercheReseauController::class, 'show'])->name('recherches-reseau.show');

            // V9. Déclarée avant {adresse}, pour qu'aucune route à paramètre ne puisse la prendre.
            Route::get('hasard', HasardController::class)->name('hasard');
            Route::get('pages/{adresse}', LirePageController::class)->name('pages.show'); // V1, V14
            Route::post('recherches', [RechercheController::class, 'application'])->name('recherches'); // V4 à V6, M8
            Route::get('liens-courts/{slug}', [LienCourtController::class, 'show'])->name('liens-courts.show'); // V12
        });

        // Les actions sans compte qui écrivent ou font travailler le réseau : elles ont leur propre limite.
        Route::middleware('throttle:publications')->group(function () {
            Route::post('recherches-reseau', [RechercheReseauController::class, 'store'])->name('recherches-reseau.store'); // V15
            Route::post('liens-courts', [LienCourtController::class, 'store'])->name('liens-courts.store'); // V11
            Route::post('signalements', [SignalementController::class, 'store'])->name('signalements.store'); // V17
        });

        // M7 : PUT pose mon vote (idempotent), DELETE le retire.
        Route::put('pages/{adresse}/vote', [VoteController::class, 'update'])->name('pages.vote.update');
        Route::delete('pages/{adresse}/vote', [VoteController::class, 'destroy'])->name('pages.vote.destroy');

        // Toujours « moi » : l'identité vient du jeton, jamais d'un id dans l'URL.
        Route::prefix('moi')->name('moi.')->group(function () {
            Route::get('/', [CompteController::class, 'show'])->name('show'); // M1
            Route::patch('/', [CompteController::class, 'update'])->name('update'); // M9
            Route::delete('/', [CompteController::class, 'destroy'])->name('destroy'); // M10

            // M2, M3, M13.
            Route::apiResource('marque-pages', MarquePageController::class)
                ->except('show')
                ->parameters(['marque-pages' => 'marquePage']);

            // M4, M5, M13. Les pages : POST en range une, PUT remplace toute la liste, DELETE en retire une.
            Route::apiResource('collections', CollectionController::class);
            Route::post('collections/{collection}/pages', [CollectionController::class, 'ajouterPage'])->name('collections.pages.store');
            Route::put('collections/{collection}/pages', [CollectionController::class, 'rangerPages'])->name('collections.pages.update');
            Route::delete('collections/{collection}/pages/{position}', [CollectionController::class, 'retirerPage'])->name('collections.pages.destroy');

            // M6.
            Route::apiResource('annotations', AnnotationController::class)->except('show');

            // V11 (mes liens), V18 (ce que j'ai signalé), M7 (mes votes).
            Route::get('liens-courts', [LienCourtController::class, 'index'])->name('liens-courts.index');
            Route::delete('liens-courts/{slug}', [LienCourtController::class, 'destroy'])->name('liens-courts.destroy');
            Route::get('signalements', [SignalementController::class, 'index'])->name('signalements.index');
            Route::get('votes', [VoteController::class, 'index'])->name('votes.index');

            // M8.
            Route::get('recherches', [HistoriqueRechercheController::class, 'index'])->name('recherches.index');
            Route::delete('recherches', [HistoriqueRechercheController::class, 'vider'])->name('recherches.vider');
            Route::delete('recherches/{id}', [HistoriqueRechercheController::class, 'destroy'])->name('recherches.destroy');

            // M11, M12.
            Route::get('export', [ExportCompteController::class, 'export'])->name('export');
            Route::post('import', [ExportCompteController::class, 'import'])->name('import');
            Route::get('import', [ExportCompteController::class, 'etatImport'])->name('import.show');
        });
    });
});
