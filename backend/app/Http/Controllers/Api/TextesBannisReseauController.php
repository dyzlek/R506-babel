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
 *
 * #[Middleware(ExigerJetonReseau::class)] : un attribut qui pose un middleware sur tout le contrôleur. Avant
 * d'arriver ici, la requête passe par ExigerJetonReseau, qui répond 401 si le jeton réseau manque ou est faux.
 */
#[Middleware(ExigerJetonReseau::class)]
class TextesBannisReseauController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // SELECT * FROM textes_bannis WHERE origine_id = <nous> AND statut = 'applique' ORDER BY id
        $textes = TexteBanni::query()
            ->where('origine_id', Bibliotheque::locale()->id)
            ->where('statut', StatutTexteBanni::Applique)
            ->orderBy('id')
            ->get();

        // Cache-Control: no-store (contrat) : posé par le middleware PasDeCache, dans routes/api.php.
        // ::collection() applique la Resource à chaque texte de la liste.
        return response()->json(['elements' => TexteBanniReseauResource::collection($textes)]);
    }
}
