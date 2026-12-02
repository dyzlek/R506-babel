<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\PagePopulaireResource;
use App\Models\Adresse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * V13 · B4 : les pages les plus populaires chez nous, c'est-à-dire chez nos membres. Le plus souvent ce sont
 * nos pages, parfois celles d'une autre bibliothèque (M13) : chacune est donnée avec sa bibliothèque.
 *
 * Le score est calculé à chaque fois (Adresse::score), jamais stocké. Une page qui contient un texte banni
 * appliqué n'est pas montrée (règle 18).
 */
class PagesPopulairesController extends Controller
{
    public function __invoke(ListeRequest $request): JsonResponse
    {
        // Deux sous-requêtes (avecScore) dans UNE requête SQL, quel que soit le nombre de pages.
        $pages = Adresse::query()
            ->whereNotNull('page')
            ->whereNull('texte_banni_id')
            ->where(fn (Builder $q) => $q->has('votes')->orHas('marquePages'))
            ->avecScore()
            ->with('bibliotheque')
            ->orderByRaw('coalesce(votes_sum_valeur, 0) + marque_pages_count desc')
            ->orderBy('id')
            ->limit($request->taille())
            ->get();

        return response()->json(['elements' => PagePopulaireResource::collection($pages)]);
    }
}
