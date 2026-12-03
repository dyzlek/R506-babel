<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Babel\Moderation;
use App\Babel\PageDesignee;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreerLienCourtRequest;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\LienCourtOuvertResource;
use App\Http\Resources\LienCourtResource;
use App\Http\Resources\LotResource;
use App\Models\Adresse;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\User;
use App\Reseau\LecteurPages;
use App\Rules\DateHeure;
use Babel\Moteur\Moteur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Liens courts (V11, V12, règle 11). Un visiteur en crée et en ouvre ; seul un membre retrouve les siens.
 *
 * Un lien court, c'est un petit code (le « slug », 8 caractères) qui mène à une page, un livre ou une
 * collection. Routes : POST /app/liens-courts (créer), GET /app/liens-courts/{slug} (ouvrir),
 * GET /app/moi/liens-courts (mes liens), DELETE /app/moi/liens-courts/{slug} (supprimer).
 */
class LienCourtController extends Controller
{
    /** Mes liens courts, du plus récent au plus ancien, avec leur nombre de visites. */
    #[Middleware('auth:sanctum')]
    public function index(ListeRequest $request): LotResource
    {
        /** @var User $membre */
        $membre = $request->user();

        $liens = $membre->liensCourts()
            ->with('adresse.bibliotheque')
            ->latest()
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($liens, LienCourtResource::class);
    }

    /**
     * V11 : créer un lien court vers une page, un livre entier ou une collection. 201.
     *
     * user('sanctum'), et pas le middleware auth:sanctum : la route accepte aussi les visiteurs.
     */
    public function store(CreerLienCourtRequest $request, Designation $designation, Moderation $moderation, LecteurPages $lecteur): LienCourtResource
    {
        /** @var User|null $auteur */
        $auteur = $request->user('sanctum');
        $passage = $request->validated('passage'); // un extrait de la page à surligner (facultatif)

        // Un nouvel objet LienCourt, pas encore enregistré.
        $lien = new LienCourt([
            'passage' => $passage,
            'expire_le' => $this->expiration($request->validated('expire_le'), $auteur),
        ]);
        $lien->user()->associate($auteur); // l'auteur, ou null pour un visiteur

        // Deux sortes de cible : une adresse (page ou livre) ou une collection.
        if ($request->validated('cible.type') === 'adresse') {
            $adresse = $designation->pageOuLivre($request->validated('cible.adresse'), $request->validated('cible.bibliotheque'));
            if ($passage !== null) {
                $this->verifierLePassage($passage, $adresse, $lecteur);
            }
            $lien->adresse()->associate($adresse);
        } else {
            if ($passage !== null) {
                throw ErreurApi::parametre('passage', 'Un passage ne va qu\'avec une page, pas avec une collection.');
            }
            $lien->collection()->associate($this->collectionVisee($request->validated('cible.id'), $auteur));
        }

        $this->enregistrerAvecUnSlugLibre($lien);

        // Étapes 3 et 4 de la modération : la page (ou les 410 pages du livre) est lue et comparée aux textes
        // bannis appliqués. Si elle en contient un, le lien existe, mais ne s'ouvre pas pour les autres.
        $lien->load('adresse.bibliotheque');
        if ($lien->adresse !== null) {
            $moderation->verifier($lien->adresse);
        }

        return new LienCourtResource($lien);
    }

    /**
     * V12 : ouvrir un lien court. Chaque ouverture compte une visite (A11 : pages les plus partagées).
     *
     * Inconnu, masqué, ou cible cachée : la même réponse 404, pour ne rien laisser deviner. Expiré : 410.
     * La visibilité passe avant l'expiration : un lien masqué ne révèle pas qu'il a existé.
     */
    public function show(Request $request, string $slug): LienCourtOuvertResource
    {
        // On charge en même temps tout ce que la réponse affichera (pas de N+1).
        $lien = LienCourt::query()
            ->with(['adresse.bibliotheque', 'collection.pagesMontrees.bibliotheque'])
            ->where('slug', $slug)
            ->first();

        /** @var User|null $lecteur */
        $lecteur = $request->user('sanctum');

        if ($lien === null || ! $lien->estVisiblePar($lecteur)) {
            throw ErreurApi::introuvable('slug');
        }
        if ($lien->estExpire()) {
            throw ErreurApi::une('ERR_SHORT_LINK_EXPIRED', 'slug', 'Ce lien court a expiré.');
        }

        // increment() : un seul UPDATE … SET visites = visites + 1 en SQL. Deux visites simultanées comptent
        // bien pour deux, ce qui ne serait pas le cas avec « lire la valeur, ajouter 1 en PHP, enregistrer ».
        $lien->increment('visites');

        return new LienCourtOuvertResource($lien);
    }

    /** Supprimer un de ses liens. 204. Celui d'un autre membre ou d'un visiteur : 404, on ne cherche que dans les siens. */
    #[Middleware('auth:sanctum')]
    public function destroy(Request $request, string $slug): Response
    {
        /** @var User $membre */
        $membre = $request->user();
        // firstOrFail : le premier résultat, ou 404 s'il n'y en a pas.
        $membre->liensCourts()->where('slug', $slug)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * Règle 11 : sans compte, un lien expire toujours, au plus tard après la durée maximale (choisie par la
     * bibliothèque). Un membre choisit, ou laisse vide : son lien n'expire pas.
     */
    private function expiration(?string $demandee, ?User $auteur): ?CarbonImmutable
    {
        $date = $demandee === null ? null : DateHeure::lire($demandee);
        if ($auteur !== null) {
            return $date; // un membre : sa date, ou null (jamais d'expiration)
        }

        // Un visiteur : au plus « maintenant + 30 jours » (réglable dans config/bibliotheque.php).
        $jours = config()->integer('bibliotheque.jours_avant_expiration_lien_visiteur');
        $maximum = CarbonImmutable::now()->addDays($jours);
        if ($date !== null && $date->greaterThan($maximum)) {
            throw ErreurApi::parametre('expire_le', "Sans compte, un lien court dure au plus $jours jours.");
        }

        return $date ?? $maximum;
    }

    /**
     * Le passage figure-t-il dans la page ? La même recherche exacte que localiser (F4) dans l'application
     * web : si elle échouait, il n'y aurait rien à surligner.
     */
    private function verifierLePassage(string $passage, Adresse $adresse, LecteurPages $lecteur): void
    {
        if ($adresse->estUnLivre()) {
            throw ErreurApi::parametre('passage', 'Un passage ne va qu\'avec une page, pas avec un livre entier.');
        }

        // La page est lue là où elle est : avec le moteur pour une des nôtres, chez le pair (POST /lectures)
        // sinon. Un pair qui ne répond pas laisse le passage non vérifié : le contrat ne prévoit pas de 502 ici,
        // et refuser le lien parce qu'un autre serveur est éteint punirait la personne pour rien.
        // « [$texte] = … » : on prend le premier (et seul) élément de la liste renvoyée.
        [$texte] = $lecteur->lire([new PageDesignee($adresse->bibliotheque->identifiant, $adresse->ecriture())]);
        if ($texte !== null && ! str_contains($texte, $passage)) {
            throw ErreurApi::parametre('passage', 'Ce passage ne figure pas dans la page.');
        }
    }

    /**
     * Une collection que tout le monde peut voir, ou une des siennes. Sinon, la même réponse que si elle
     * n'existait pas : on ne révèle pas qu'une collection privée existe.
     */
    private function collectionVisee(string $id, ?User $auteur): Collection
    {
        // WHERE id = ? AND (visible par tous OR user_id = <auteur>)
        return Collection::query()
            ->whereKey($id)
            ->where(function (Builder $q) use ($auteur): void {
                $q->where(fn (Builder $publiques) => $publiques->visibles());
                if ($auteur !== null) {
                    $q->orWhere('user_id', $auteur->id);
                }
            })
            ->first() ?? throw ErreurApi::introuvable('id');
    }

    /**
     * Le slug est tiré au hasard ; deux tirages identiques sont très improbables, mais c'est l'index unique
     * de la base qui le garantit. En cas de collision, on retire un slug (quelques essais suffisent).
     */
    private function enregistrerAvecUnSlugLibre(LienCourt $lien): void
    {
        // for sans condition d'arrêt (« ; ; ») : on sort par le return (réussi) ou le throw (5 échecs).
        for ($essai = 1; ; $essai++) {
            $lien->slug = LienCourt::nouveauSlug();
            try {
                $lien->save();

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($essai === 5) {
                    throw $e;
                }
            }
        }
    }
}
