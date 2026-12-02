<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\CollectionPubliqueResource;
use App\Http\Resources\LotResource;
use App\Models\Collection;

/**
 * V13 · B3 : les collections publiques, lisibles sans compte, par un visiteur comme par une autre
 * bibliothèque. Une collection privée, masquée ou inconnue reçoit la même réponse 404.
 */
class CollectionPubliqueController extends Controller
{
    /** La plus récemment modifiée d'abord, avec son nombre de pages (une seule requête, grâce à withCount). */
    public function index(ListeRequest $request): LotResource
    {
        $collections = Collection::query()
            ->visibles()
            ->withCount('pagesMontrees')
            ->latest('updated_at')
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($collections, CollectionPubliqueResource::class);
    }

    /**
     * Avec ses pages dans l'ordre. L'identifiant reste un texte : un nombre trop grand pour un entier PHP doit
     * donner un 404, pas une erreur 500.
     */
    public function show(string $id): CollectionPubliqueResource
    {
        return new CollectionPubliqueResource(
            Collection::query()->visibles()->with('pagesMontrees.bibliotheque')->findOrFail($id)
        );
    }
}
