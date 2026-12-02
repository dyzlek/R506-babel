<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Requests\SignalerRequest;
use App\Http\Resources\LotResource;
use App\Http\Resources\SignalementResource;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Signalements (V17, V18, règles 13 à 15). L'administrateur les traite dans le back-office (A4).
 */
class SignalementController extends Controller
{
    /**
     * V17 : signaler un contenu publié. Auteur nul pour un visiteur (règle 13). 201 ; si ce membre l'avait
     * déjà signalé, 200 avec son signalement existant, pas de doublon.
     */
    public function store(SignalerRequest $request): JsonResponse
    {
        /** @var User|null $auteur */
        $auteur = $request->user('sanctum');
        $contenu = $this->contenuPublie($request->validated('cible.type'), $request->validated('cible.id'));

        $existant = $contenu->signalementDe($auteur);
        if ($existant !== null) {
            return (new SignalementResource($existant->load('lienCourt')))->response()->setStatusCode(200);
        }

        $signalement = new Signalement(['motif' => $request->validated('motif')]);
        // La clé étrangère de la cible : annotation_id, collection_id ou lien_court_id (règle 13).
        $signalement->setAttribute($contenu->getForeignKey(), $contenu->getKey());
        $signalement->auteur()->associate($auteur);
        $signalement->save();

        // refresh : le statut « en_attente » est posé par la base, Eloquent ne relit pas la ligne tout seul.
        return (new SignalementResource($signalement->refresh()->load('lienCourt')))->response()->setStatusCode(201);
    }

    /**
     * V18 · règle 15 : mes signalements. L'application web retire ces contenus de ce qu'elle me montre ; un
     * visiteur garde sa liste dans son navigateur.
     */
    #[Middleware('auth:sanctum')]
    public function index(ListeRequest $request): LotResource
    {
        /** @var User $membre */
        $membre = $request->user();

        $signalements = $membre->signalements()
            ->with('lienCourt')
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($signalements, SignalementResource::class);
    }

    /**
     * Le contenu visé, s'il est publié, c'est-à-dire visible par un visiteur. Privé, masqué ou inconnu : la
     * même réponse 404, pour ne rien laisser deviner.
     */
    private function contenuPublie(string $type, string $id): Annotation|Collection|LienCourt
    {
        $contenu = match ($type) {
            'annotation' => Annotation::query()->whereKey($id)->visiblesPour(null)->first(),
            'collection' => Collection::query()->whereKey($id)->visibles()->first(),
            default => LienCourt::query()->with(['adresse', 'collection'])->where('slug', $id)->first(),
        };

        if ($contenu === null || ($contenu instanceof LienCourt && ! $contenu->estVisiblePar(null))) {
            throw ErreurApi::introuvable('id');
        }

        return $contenu;
    }
}
