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
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Mes annotations (M6, règle 9) : annoter une page, modifier, supprimer, choisir publique ou privée. Seuls
 * les membres annotent. Les annotations d'une page se lisent avec la page (V14, LirePageController).
 *
 * Le texte d'une annotation n'est pas vérifié automatiquement : il se signale (V17). C'est la PAGE annotée
 * qui est comparée aux textes bannis, quand l'annotation est publique.
 */
#[Middleware('auth:sanctum')]
class AnnotationController extends Controller
{
    /** Publiques et privées, la plus récente d'abord. */
    public function index(ListeRequest $request): LotResource
    {
        $annotations = $this->membre($request)->annotations()
            ->with(['user', 'adresse.bibliotheque'])
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($annotations, AnnotationResource::class);
    }

    /** M6 : annoter une page (d'ici, ou d'ailleurs comme un marque-page, M13). 201. */
    public function store(AnnoterRequest $request, Designation $designation, Moderation $moderation): AnnotationResource
    {
        $page = $designation->page($request->validated('adresse'), $request->validated('bibliotheque'));

        // Plusieurs annotations du même membre sur la même page sont permises : le MLD n'a pas d'unicité.
        $annotation = $this->membre($request)->annotations()->create([
            'adresse_id' => $page->id,
            ...$request->safe()->only(['contenu', 'est_publique']),
        ]);

        return $this->verifiee($annotation, $moderation);
    }

    /**
     * M6 : modifier le texte ou la visibilité. Une annotation masquée par l'administrateur le reste
     * (masque_le n'est pas modifiable ici) : la réécrire ne la fait pas réapparaître.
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
        $annotation->load(['user', 'adresse.bibliotheque']);

        if ($annotation->est_publique) {
            $moderation->verifierAvantPublication($annotation->adresse);
        }

        return new AnnotationResource($annotation);
    }

    private function membre(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
