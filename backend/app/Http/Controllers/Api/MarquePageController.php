<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\GarderMarquePageRequest;
use App\Http\Requests\MarquePagesRequest;
use App\Http\Requests\ModifierMarquePageRequest;
use App\Http\Resources\LotResource;
use App\Http\Resources\MarquePageResource;
use App\Models\Adresse;
use App\Models\MarquePage;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException; // lancée quand un index unique de la base refuse une ligne
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Marque-pages (M2, M3, M13, règle 7), réservés aux membres connectés.
 *
 * Routes (apiResource) : GET /app/moi/marque-pages, POST, PATCH /{id}, DELETE /{id}.
 */
#[Middleware('auth:sanctum')]
class MarquePageController extends Controller
{
    /**
     * M3 : mes marque-pages, du plus récent au plus ancien, au besoin filtrés. Une bibliothèque inconnue donne
     * une liste vide, pas une erreur : c'est un filtre, pas une page à lire.
     *
     * with() charge les adresses et leurs bibliothèques en 2 requêtes, quel que soit le nombre de marque-pages
     * (sans lui : une requête par ligne, et preventLazyLoading lèverait une exception).
     */
    public function index(MarquePagesRequest $request, #[CurrentUser] User $membre): LotResource
    {
        // Les deux filtres facultatifs de l'URL : ?bibliotheque=… et ?livre=…
        $bibliotheque = $request->validated('bibliotheque');
        $livre = $request->validated('livre');

        // when(condition, fn) : ajoute la partie de requête seulement si la condition est vraie.
        // whereRelation('adresse.bibliotheque', 'identifiant', …) : filtre sur une colonne d'une table liée.
        $marquePages = $membre->marquePages()
            ->when($bibliotheque !== null, fn (Builder $q) => $q
                ->whereRelation('adresse.bibliotheque', 'identifiant', $bibliotheque))
            // Règle 3 : toutes les pages d'un livre partagent la même empreinte_livre (colonne indexée).
            ->when($livre !== null, fn (Builder $q) => $q
                ->whereRelation('adresse', 'empreinte_livre', Adresse::empreinteDe((string) $livre)))
            ->with('adresse.bibliotheque')
            ->latest()
            ->latest('id') // départage deux marque-pages créés dans la même seconde
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($marquePages, MarquePageResource::class);
    }

    /** M2 · M13 : garder une page, d'ici ou d'ailleurs. 201. */
    public function store(GarderMarquePageRequest $request, Designation $designation, #[CurrentUser] User $membre): MarquePageResource
    {
        $page = $designation->page($request->validated('adresse'), $request->validated('bibliotheque'));

        // Règle 7 : une seule fois la même page par membre. L'index unique de la base tranche (même si deux
        // requêtes arrivent en même temps) ; on traduit son refus en 409.
        try {
            $marquePage = $membre->marquePages()->create([
                'adresse_id' => $page->id,
                'titre' => $request->validated('titre'),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ErreurApi::une('ERR_ALREADY_EXISTS', 'adresse', 'Cette page est déjà dans vos marque-pages.');
        }

        // Une Resource tout juste créée répond 201 (Laravel le sait : le modèle vient d'être créé).
        return new MarquePageResource($marquePage->load('adresse.bibliotheque'));
    }

    /** Changer le titre (null le retire). Celui d'un autre membre : 404, comme s'il n'existait pas (Policy). */
    #[Authorize('update', 'marquePage')]
    public function update(ModifierMarquePageRequest $request, MarquePage $marquePage): MarquePageResource
    {
        $marquePage->update($request->validated());

        return new MarquePageResource($marquePage->load('adresse.bibliotheque'));
    }

    /** M3 : retirer un marque-page. 204. L'adresse reste : d'autres contenus peuvent la désigner. */
    #[Authorize('delete', 'marquePage')]
    public function destroy(MarquePage $marquePage): Response
    {
        $marquePage->delete();

        return response()->noContent();
    }
}
