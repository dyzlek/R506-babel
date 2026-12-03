<?php

namespace App\Http\Controllers\Api;

use App\Actions\RefuserDoublons;
use App\Auth\VerifierIdentifiants;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConnexionRequest;
use App\Http\Requests\InscriptionRequest;
use App\Http\Resources\SessionResource;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * V19 créer un compte, M1 se connecter et se déconnecter. Le contrat impose un jeton Sanctum, envoyé
 * ensuite dans « Authorization: Bearer … » : pas de cookie de session sur l'API.
 *
 * Le jeton en clair n'est montré qu'ici, une seule fois : la base n'en garde que le SHA-256.
 *
 * Routes : POST /app/auth/inscription, POST /app/auth/connexion, POST /app/auth/deconnexion.
 */
class AuthController extends Controller
{
    /** V19 : 201 avec la session ouverte. Le compte est toujours un membre : role n'est jamais lu ici. */
    public function inscription(InscriptionRequest $request, RefuserDoublons $refuserDoublons): SessionResource
    {
        $profil = $request->safe()->only(['pseudo', 'email']);
        // RefuserDoublons est une classe « invocable » : on l'appelle comme une fonction. 409 si pseudo ou email pris.
        $refuserDoublons($profil);

        try {
            // « hashed » (cast du modèle) hache le mot de passe : il n'est jamais rangé en clair.
            $membre = User::query()->create([...$profil, 'password' => $request->validated('mot_de_passe')]);
        } catch (UniqueConstraintViolationException $e) {
            // Deux inscriptions au même instant passent toutes les deux la vérification ci-dessus : c'est
            // l'index unique de la base qui tranche. On revérifie pour répondre 409 et pas 500.
            $refuserDoublons($profil);

            throw $e; // cas très improbable : on relance l'erreur d'origine (500, dans le journal)
        }

        return $this->ouvrirLaSession($membre);
    }

    /**
     * M1 : 200 avec un nouveau jeton. Email inconnu ou mot de passe faux : le même 401, pour ne pas révéler
     * qui a un compte. « Suspendu » (403, A2) n'est dit qu'après un mot de passe juste : un inconnu n'apprend rien.
     */
    public function connexion(ConnexionRequest $request, VerifierIdentifiants $verifier): SessionResource
    {
        // VerifierIdentifiants renvoie le membre si l'email et le mot de passe sont justes, sinon null.
        $membre = $verifier($request->validated('email'), $request->validated('mot_de_passe'));

        if ($membre === null) {
            throw ErreurApi::une('ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.');
        }

        return $this->ouvrirLaSession($membre);
    }

    /** M1 : 204. Seul le jeton de cet appel est révoqué : les autres appareils restent connectés. */
    #[Middleware('auth:sanctum')]
    public function deconnexion(Request $request): Response
    {
        // currentAccessToken() : le jeton envoyé avec CETTE requête.
        $jeton = $request->user()?->currentAccessToken();

        if ($jeton instanceof PersonalAccessToken) {
            $jeton->delete(); // supprimé de la table personal_access_tokens : il ne vaut plus rien
        }

        return response()->noContent();
    }

    /** L'inscription et la connexion finissent ici : une seule règle pour les deux. */
    private function ouvrirLaSession(User $membre): SessionResource
    {
        // A2 : un compte suspendu n'ouvre jamais de session. Vérifié après le mot de passe : un inconnu
        // n'apprend rien. La connexion GitHub fait la même vérification, dans GithubController.
        if ($membre->estSuspendu()) {
            throw ErreurApi::une('ERR_ACCOUNT_SUSPENDED', null, 'Ce compte est suspendu.');
        }

        // Le même événement que la connexion par formulaire : NoterDerniereConnexion note la date (A1).
        event(new Login('sanctum', $membre, remember: false));

        // createToken crée le jeton en base (haché) ; plainTextToken est sa version en clair, montrée une seule fois.
        return new SessionResource($membre, $membre->createToken('application web')->plainTextToken);
    }
}
