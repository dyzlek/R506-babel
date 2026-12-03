<?php

namespace App\Http\Controllers\Api;

use App\Actions\RefuserDoublons;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ModifierCompteRequest;
use App\Http\Requests\SupprimerCompteRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash; // comparer un mot de passe tapé avec son empreinte en base

/**
 * Mon compte : M1 qui suis-je, M9 modifier, M10 supprimer (RGPD).
 *
 * Toujours « mon » compte : l'identité vient du jeton (#[CurrentUser]), jamais d'un id dans l'URL. Il n'y a
 * donc rien à autoriser de plus : pas de Policy, on ne peut viser personne d'autre.
 *
 * Routes : GET, PATCH et DELETE /app/moi.
 */
#[Middleware('auth:sanctum')]
class CompteController extends Controller
{
    /** L'application web l'appelle au démarrage pour savoir si son jeton est encore valide (401 sinon). */
    public function show(#[CurrentUser] User $membre): UtilisateurResource
    {
        return new UtilisateurResource($membre);
    }

    /** M9 : pseudo, email et/ou mot de passe. Ce qui n'est pas envoyé ne change pas. */
    public function update(ModifierCompteRequest $request, RefuserDoublons $refuserDoublons, #[CurrentUser] User $membre): UtilisateurResource
    {
        // Changer l'email ou le mot de passe demande le mot de passe actuel (si le compte en a un).
        if ($request->demandeUneConfirmation()) {
            $this->confirmer($membre, $request->validated('mot_de_passe_actuel'), 'mot_de_passe_actuel');
        }

        $profil = $request->safe()->only(['pseudo', 'email']);
        $refuserDoublons($profil, $membre); // 409 si le nouveau pseudo ou email est déjà à quelqu'un d'autre

        $nouveau = $request->validated('mot_de_passe');
        $membre->update($nouveau === null ? $profil : [...$profil, 'password' => $nouveau]); // haché par le cast « hashed »

        if ($nouveau !== null) {
            // Si l'ancien mot de passe a fui, l'intrus perd l'accès. Seul le jeton de cet appel est gardé.
            $this->couperLesAcces($membre, saufJetonCourant: true);
        }

        return new UtilisateurResource($membre);
    }

    /**
     * M10 · règle 19 : supprimer mon compte. 204. Les clés étrangères en cascade effacent marque-pages,
     * collections, annotations, votes, recherches et liens courts ; les signalements restent, sans auteur
     * (nullOnDelete).
     */
    public function destroy(SupprimerCompteRequest $request, #[CurrentUser] User $membre): Response
    {
        // Un compte GitHub n'a pas de mot de passe : il confirme avec son pseudo (voir SupprimerCompteRequest).
        if ($membre->password !== null) {
            $this->confirmer($membre, $request->validated('mot_de_passe'), 'mot_de_passe');
        }

        // Les jetons n'ont pas de clé étrangère (relation polymorphe) : la base ne les effacerait pas.
        $this->couperLesAcces($membre);
        $membre->delete();

        return response()->noContent();
    }

    /** Le mot de passe redemandé est faux : 401 ERR_INVALID_CREDENTIALS, comme à la connexion. */
    private function confirmer(User $membre, string $motDePasse, string $champ): void
    {
        // Hash::check hache le mot de passe tapé et le compare à l'empreinte rangée en base.
        if (! Hash::check($motDePasse, (string) $membre->password)) {
            throw ErreurApi::une('ERR_INVALID_CREDENTIALS', $champ, 'Le mot de passe est incorrect.');
        }
    }

    /** Les jetons de l'API, et les sessions des pages Blade et du back-office (SESSION_DRIVER=database). */
    private function couperLesAcces(User $membre, bool $saufJetonCourant = false): void
    {
        $jetons = $membre->tokens();
        if ($saufJetonCourant) {
            // whereKeyNot : tous sauf celui-là (le jeton de la requête en cours).
            $jetons->whereKeyNot($membre->currentAccessToken()->getKey());
        }
        $jetons->delete();

        DB::table('sessions')->where('user_id', $membre->id)->delete();
    }
}
