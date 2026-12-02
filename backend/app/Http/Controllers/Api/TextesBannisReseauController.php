<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutTexteBanni;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ExigerJetonReseau;
use App\Http\Resources\TexteBanniReseauResource;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * A6 · B5 · règle 17 : la liste de NOS textes bannis, pour les autres bibliothèques du réseau. La seule
 * route de la porte réseau qui exige un jeton.
 *
 * Seulement ceux d'origine locale et appliqués : un texte levé (rejete) n'est plus publié, et on ne
 * republie jamais un texte venu d'ailleurs (chaque bibliothèque ne publie que ses propres décisions).
 */
#[Middleware(ExigerJetonReseau::class)]
class TextesBannisReseauController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $textes = TexteBanni::query()
            ->where('origine_id', Bibliotheque::locale()->id)
            ->where('statut', StatutTexteBanni::Applique)
            ->orderBy('id')
            ->get();

        // no-store : une liste réservée aux porteurs du jeton ne doit rester dans aucun cache.
        return response()
            ->json(['elements' => TexteBanniReseauResource::collection($textes)])
            ->header('Cache-Control', 'no-store');
    }
}
