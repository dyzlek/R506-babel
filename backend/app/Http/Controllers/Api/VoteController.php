<?php

namespace App\Http\Controllers\Api;

use App\Babel\ContextePage;
use App\Babel\Designation;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Requests\VoterRequest;
use App\Http\Resources\EtatVoteResource;
use App\Http\Resources\LotResource;
use App\Http\Resources\VoteResource;
use App\Models\Adresse;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

/**
 * M7 : voter pour (1) ou contre (−1) une page. Règle 10 : un vote par membre et par page, la clé composée de
 * la table votes l'impose. Revoter change la valeur, on ne cumule pas.
 *
 * PUT plutôt que POST : on pose « mon vote sur cette page », et le même PUT envoyé deux fois donne le même
 * état (idempotent). Les deux routes renvoient le score à jour : l'application web n'a rien à relire.
 *
 * Routes : GET /app/moi/votes (index), PUT et DELETE /app/pages/{adresse}/vote (update, destroy).
 */
#[Middleware('auth:sanctum')]
class VoteController extends Controller
{
    /** Mes votes, du plus récent au plus ancien. */
    public function index(ListeRequest $request, #[CurrentUser] User $membre): LotResource
    {
        $votes = $membre->votes()
            ->with('adresse.bibliotheque')
            ->latest('created_at')
            ->orderByDesc('adresse_id') // la table n'a pas d'id : départage deux votes de la même seconde
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($votes, VoteResource::class);
    }

    /** Poser ou changer mon vote. VoterRequest a vérifié que « valeur » vaut 1 ou −1. */
    public function update(VoterRequest $request, string $adresse, Designation $designation, #[CurrentUser] User $membre): EtatVoteResource
    {
        // L'adresse est vérifiée (F5) puis enregistrée si besoin ; $page est sa ligne dans la table adresses.
        $page = $designation->page($adresse, $request->query('bibliotheque'));

        // upsert : UNE requête qui crée la ligne si elle manque, sinon change la valeur (clé composée
        // user_id + adresse_id, règle 10). created_at garde la date du premier vote. On passe par la table
        // et non par la relation : syncWithoutDetaching voudrait dater une colonne updated_at que votes n'a pas.
        // Arguments : les lignes à écrire, les colonnes qui identifient une ligne, les colonnes à mettre à jour.
        DB::table('votes')->upsert(
            [['user_id' => $membre->id, 'adresse_id' => $page->id, 'valeur' => $request->integer('valeur')]],
            ['user_id', 'adresse_id'],
            ['valeur'],
        );

        // La réponse : le nouveau score et mon vote (EtatVoteResource).
        return new EtatVoteResource(new ContextePage($page->bibliotheque, $adresse, $membre));
    }

    /** Sans vote à retirer, la réponse est la même. Et retirer n'enregistre rien : l'adresse est seulement cherchée. */
    public function destroy(Request $request, string $adresse, Designation $designation, #[CurrentUser] User $membre): EtatVoteResource
    {
        $designation->exigerUnePage($adresse);
        $bibliotheque = $designation->bibliotheque($request->query('bibliotheque'));

        // On cherche la ligne de l'adresse SANS la créer (designant + first, pas enregistrer).
        $page = Adresse::query()->designant($bibliotheque, $adresse)->first();
        if ($page !== null) {
            // detach : supprime la ligne de la table votes qui relie ce membre à cette page.
            $membre->pagesVotees()->detach($page->id);
        }

        return new EtatVoteResource(new ContextePage($bibliotheque, $adresse, $membre));
    }
}
