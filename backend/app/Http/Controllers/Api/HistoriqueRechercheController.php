<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\LotResource;
use App\Http\Resources\RecherchePasseeResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * M8 : revoir mes recherches passées (règle 12). Rien d'autre que le texte normalisé, le mode et la portée :
 * l'adresse n'est pas gardée, l'application web relance la recherche pour la retrouver.
 *
 * On part toujours de SES recherches : celle d'un autre donne 404, comme si elle n'existait pas (pas besoin
 * de Policy).
 */
#[Middleware('auth:sanctum')]
class HistoriqueRechercheController extends Controller
{
    /** La plus récente d'abord. */
    public function index(ListeRequest $request): LotResource
    {
        $recherches = $this->membre($request)->recherches()
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($recherches, RecherchePasseeResource::class);
    }

    /** Vider tout son historique. 204, même s'il est déjà vide. */
    public function vider(Request $request): Response
    {
        $this->membre($request)->recherches()->delete();

        return response()->noContent();
    }

    /** Effacer une seule recherche. 204. */
    public function destroy(Request $request, string $id): Response
    {
        $this->membre($request)->recherches()->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function membre(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
