<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Babel\Moderation;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnoterRequest;
use App\Http\Requests\ListeRequest;
use App\Http\Requests\ModifierAnnotationRequest;
use App\Http\Resources\AnnotationResource;
use App\Http\Resources\LotResource;
use App\Models\Annotation;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Mes annotations (M6, règle 9) : annoter une page, modifier, supprimer, choisir publique ou privée. Seuls
 * les membres annotent. Les annotations d'une page se lisent avec la page (V14, LirePageController).
 *
 * Le texte d'une annotation n'est pas vérifié automatiquement : il se signale (V17). C'est la PAGE annotée
 * qui est comparée aux textes bannis, quand l'annotation est publique.
 *
 * Un contrôleur « ressource » : index (liste), store (créer), update (modifier), destroy (supprimer),
 * déclarés en une ligne par Route::apiResource dans routes/api.php.
 */
#[Middleware('auth:sanctum')]
class AnnotationController extends Controller
{
    /** Publiques et privées, la plus récente d'abord. */
    public function index(ListeRequest $request, #[CurrentUser] User $membre): LotResource
    {
        $annotations = $membre->annotations()
            ->with(['user', 'adresse.bibliotheque'])
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($annotations, AnnotationResource::class);
    }

    /** M6 : annoter une page (d'ici, ou d'ailleurs comme un marque-page, M13). 201. */
    public function store(AnnoterRequest $request, Designation $designation, Moderation $moderation, #[CurrentUser] User $membre): AnnotationResource
    {
        $page = $designation->page($request->validated('adresse'), $request->validated('bibliotheque'));

        // Plusieurs annotations du même membre sur la même page sont permises : le MLD n'a pas d'unicité.
        // create() à travers la relation remplit user_id tout seul. safe()->only([...]) : seulement ces
        // champs validés, rien d'autre de la requête.
        $annotation = $membre->annotations()->create([
            'adresse_id' => $page->id,
            ...$request->safe()->only(['contenu', 'est_publique']),
        ]);

        return $this->verifiee($annotation, $moderation);
    }

    /**
     * M6 : modifier le texte ou la visibilité. Une annotation masquée par l'administrateur le reste
     * (masque_le n'est pas modifiable ici) : la réécrire ne la fait pas réapparaître.
     *
     * Annotation $annotation : Laravel cherche l'annotation dont l'id est dans l'URL (« liaison de modèle »),
     * ou répond 404. #[Authorize('update', 'annotation')] demande ensuite à AnnotationPolicy::update si ce
     * membre a le droit (sinon 404 aussi, pour ne pas avouer qu'elle existe).
     */
    #[Authorize('update', 'annotation')]
    public function update(ModifierAnnotationRequest $request, Annotation $annotation, Moderation $moderation): AnnotationResource
    {
        $annotation->update($request->validated());

        return $this->verifiee($annotation, $moderation);
    }

    /** M6 : supprimer. 204. Ses signalements partent avec elle (règle 13, cascade). */
    #[Authorize('delete', 'annotation')]
    public function destroy(Annotation $annotation): Response
    {
        $annotation->delete();

        return response()->noContent();
    }

    /** Étape 3 de la modération : publier, c'est faire comparer la page visée aux textes bannis appliqués. */
    private function verifiee(Annotation $annotation, Moderation $moderation): AnnotationResource
    {
        // load : charge les relations dont la Resource a besoin (l'auteur, l'adresse et sa bibliothèque).
        $annotation->load(['user', 'adresse.bibliotheque']);

        if ($annotation->est_publique) {
            $moderation->verifier($annotation->adresse);
        }

        return new AnnotationResource($annotation);
    }
}
