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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;

/**
 * M11 exporter, M12 importer. Le travail est dans App\Babel\ExportCompte et ImportCompte : le contrôleur
 * ne fait que relier la requête HTTP à ces deux classes (et ils se testent sans HTTP).
 */
#[Middleware('auth:sanctum')]
class ExportCompteController extends Controller
{
    /**
     * Un fichier JSON à télécharger (Content-Disposition: attachment). Jamais en cache : ce sont des données
     * personnelles (no-store).
     */
    public function export(Request $request, ExportCompte $export): JsonResponse
    {
        $fichier = sprintf('babel-export-%s-%s.json', Bibliotheque::locale()->identifiant, now()->format('Y-m-d'));

        return response()
            ->json($export->pour($this->membre($request)), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Content-Disposition', 'attachment; filename="'.$fichier.'"')
            ->header('Cache-Control', 'no-store');
    }

    /** 202 : les données sont là, mais les adresses d'ailleurs restent à convertir en tâche de fond. */
    public function import(ImporterCompteRequest $request, ImportCompte $import): JsonResponse
    {
        $resultat = $import->importer($this->membre($request), $request->fichier());
        if ($resultat['a_convertir'] > 0) {
            ConvertirAdressesImportees::dispatch();
        }

        return response()->json($resultat, 202);
    }

    /**
     * Combien d'adresses importées désignent encore leur ancienne bibliothèque. La conversion se fait en tâche de
     * fond (ConvertirAdressesImportees) : l'application web peut afficher ce nombre jusqu'à zéro.
     */
    public function etatImport(Request $request): JsonResponse
    {
        $membre = $this->membre($request);
        $tentative = Cache::get(ConvertirAdressesImportees::cleTentative($membre->id));

        return response()->json([
            'a_convertir' => $membre->marquePages()->where('a_convertir', true)->count()
                + CollectionPage::query()->where('a_convertir', true)->whereIn('collection_id', $membre->collections()->select('id'))->count()
                + $membre->annotations()->where('a_convertir', true)->count(),
            'derniere_tentative_le' => is_string($tentative) ? $tentative : null,
        ]);
    }

    private function membre(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
