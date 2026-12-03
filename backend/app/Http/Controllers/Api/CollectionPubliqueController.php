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
 *
 * Deux actions : index (GET /collections, la liste) et show (GET /collections/{id}, une seule).
 */
class CollectionPubliqueController extends Controller
{
    /** La plus récemment modifiée d'abord, avec son nombre de pages (une seule requête, grâce à withCount). */
    public function index(ListeRequest $request): LotResource
    {
        $collections = Collection::query()
            ->visibles()                    // scope du modèle : publiques et non masquées
            ->withCount('pagesMontrees')    // ajoute pages_montrees_count, calculé en SQL
            ->latest('updated_at')
            ->latest('id')
            // paginate : découpe en lots ; taille() et lot() viennent des paramètres ?taille=…&lot=… de l'URL.
            ->paginate($request->taille(), page: $request->lot());

        // LotResource met la liste dans la forme commune du contrat ({elements, lot, taille, total…}).
        return new LotResource($collections, CollectionPubliqueResource::class);
    }

    /**
     * Avec ses pages dans l'ordre. L'identifiant reste un texte : un nombre trop grand pour un entier PHP doit
     * donner un 404, pas une erreur 500.
     */
    public function show(string $id): CollectionPubliqueResource
    {
        // findOrFail : trouve la ligne par son id, ou lance une erreur que Laravel transforme en 404.
        return new CollectionPubliqueResource(
            Collection::query()->visibles()->with('pagesMontrees.bibliotheque')->findOrFail($id)
        );
    }
}
