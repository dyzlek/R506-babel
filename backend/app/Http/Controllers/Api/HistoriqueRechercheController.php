<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\LotResource;
use App\Http\Resources\RecherchePasseeResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * M8 : revoir mes recherches passées (règle 12). Rien d'autre que le texte normalisé, le mode et la portée :
 * l'adresse n'est pas gardée, l'application web relance la recherche pour la retrouver.
 *
 * On part toujours de SES recherches : celle d'un autre donne 404, comme si elle n'existait pas (pas besoin
 * de Policy).
 *
 * #[Middleware('auth:sanctum')] : toutes les actions exigent un jeton valide (sinon 401).
 * #[CurrentUser] User $membre : Laravel remplit ce paramètre avec le membre du jeton. L'identité vient
 * toujours du jeton, jamais d'un identifiant envoyé par le client.
 */
#[Middleware('auth:sanctum')]
class HistoriqueRechercheController extends Controller
{
    /** La plus récente d'abord. */
    public function index(ListeRequest $request, #[CurrentUser] User $membre): LotResource
    {
        // $membre->recherches() : la relation « ses recherches » (WHERE user_id = <son id>).
        $recherches = $membre->recherches()
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($recherches, RecherchePasseeResource::class);
    }

    /** Vider tout son historique. 204, même s'il est déjà vide. */
    public function vider(#[CurrentUser] User $membre): Response
    {
        $membre->recherches()->delete();

        // noContent() : une réponse 204, sans corps.
        return response()->noContent();
    }

    /** Effacer une seule recherche. 204. */
    public function destroy(string $id, #[CurrentUser] User $membre): Response
    {
        // Cherchée parmi SES recherches seulement : celle d'un autre n'est pas trouvée, donc 404.
        $membre->recherches()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
