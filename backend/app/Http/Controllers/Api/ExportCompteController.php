<?php

namespace App\Http\Controllers\Api;

use App\Babel\ExportCompte;
use App\Babel\ImportCompte;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImporterCompteRequest;
use App\Jobs\ConvertirAdressesImportees;
use App\Models\Bibliotheque;
use App\Models\CollectionPage;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;

/**
 * M11 exporter, M12 importer. Le travail est dans App\Babel\ExportCompte et ImportCompte : le contrôleur
 * ne fait que relier la requête HTTP à ces deux classes (et ils se testent sans HTTP).
 *
 * Trois routes, toutes réservées à un membre connecté : GET /app/moi/export, POST /app/moi/import,
 * GET /app/moi/import (où en est la conversion).
 */
#[Middleware('auth:sanctum')]
class ExportCompteController extends Controller
{
    /**
     * Un fichier JSON à télécharger (Content-Disposition: attachment). Jamais en cache : ce sont des données
     * personnelles (no-store, posé par le middleware PasDeCache dans routes/api.php).
     */
    public function export(ExportCompte $export, #[CurrentUser] User $membre): JsonResponse
    {
        // Le nom du fichier proposé au navigateur, par exemple « babel-export-dylan-babel-2026-12-03.json ».
        $fichier = sprintf('babel-export-%s-%s.json', Bibliotheque::locale()->identifiant, now()->format('Y-m-d'));

        // Options JSON : joliment indenté, accents et « / » écrits tels quels (plus lisible pour un humain).
        // Content-Disposition: attachment : le navigateur propose de télécharger au lieu d'afficher.
        return response()
            ->json($export->pour($membre), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Content-Disposition', 'attachment; filename="'.$fichier.'"');
    }

    /** 202 : les données sont là, mais les adresses d'ailleurs restent à convertir en tâche de fond. */
    public function import(ImporterCompteRequest $request, ImportCompte $import, #[CurrentUser] User $membre): JsonResponse
    {
        // ImporterCompteRequest a déjà vérifié tout le fichier ; fichier() renvoie son contenu décodé.
        $resultat = $import->importer($membre, $request->fichier());
        if ($resultat['a_convertir'] > 0) {
            ConvertirAdressesImportees::dispatch(); // la conversion part dans la file d'attente
        }

        return response()->json($resultat, 202);
    }

    /**
     * Combien d'adresses importées désignent encore leur ancienne bibliothèque. La conversion se fait en tâche de
     * fond (ConvertirAdressesImportees) : l'application web peut afficher ce nombre jusqu'à zéro.
     */
    public function etatImport(#[CurrentUser] User $membre): JsonResponse
    {
        // La date de la dernière tentative de conversion, rangée dans le cache par la tâche.
        $tentative = Cache::get(ConvertirAdressesImportees::cleTentative($membre->id));

        // On additionne trois comptages : marque-pages, pages de ses collections et annotations encore à convertir.
        // select('id') : une sous-requête « les id de ses collections », sans les charger en PHP.
        return response()->json([
            'a_convertir' => $membre->marquePages()->where('a_convertir', true)->count()
                + CollectionPage::query()->where('a_convertir', true)->whereIn('collection_id', $membre->collections()->select('id'))->count()
                + $membre->annotations()->where('a_convertir', true)->count(),
            'derniere_tentative_le' => is_string($tentative) ? $tentative : null,
        ]);
    }
}
