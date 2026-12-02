<?php

namespace App\Http\Controllers\Api;

use App\Actions\RefuserDoublons;
use App\Auth\CodesDeConnexion;
use App\Auth\VerifierIdentifiants;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConnexionRequest;
use App\Http\Requests\EchangerCodeGithubRequest;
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
 */
class AuthController extends Controller
{
    /** V19 : 201 avec la session ouverte. Le compte est toujours un membre : role n'est jamais lu ici. */
    public function inscription(InscriptionRequest $request, RefuserDoublons $refuserDoublons): SessionResource
    {
        $profil = $request->safe()->only(['pseudo', 'email']);
        $refuserDoublons($profil);

        try {
            // « hashed » (cast du modèle) hache le mot de passe : il n'est jamais rangé en clair.
            $membre = User::query()->create([...$profil, 'password' => $request->validated('mot_de_passe')]);
        } catch (UniqueConstraintViolationException $e) {
            // Deux inscriptions au même instant passent toutes les deux la vérification ci-dessus : c'est
            // l'index unique de la base qui tranche. On revérifie pour répondre 409 et pas 500.
            $refuserDoublons($profil);

            throw $e;
        }

        return $this->ouvrirLaSession($membre);
    }

    /**
     * M1 : 200 avec un nouveau jeton. Email inconnu ou mot de passe faux : le même 401, pour ne pas révéler
     * qui a un compte. « Suspendu » (403, A2) n'est dit qu'après un mot de passe juste : un inconnu n'apprend rien.
     */
    public function connexion(ConnexionRequest $request, VerifierIdentifiants $verifier): SessionResource
    {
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
        $jeton = $request->user()?->currentAccessToken();

        if ($jeton instanceof PersonalAccessToken) {
            $jeton->delete();
        }

        return response()->noContent();
    }

    /**
     * Hors contrat (la connexion GitHub est un choix de notre bibliothèque) : échange le code à usage unique remis
     * au retour de GitHub contre un jeton, avec la même réponse que la connexion par mot de passe. Code inconnu,
     * expiré ou déjà utilisé : le même 401 vague que des identifiants faux.
     */
    public function github(EchangerCodeGithubRequest $request, CodesDeConnexion $codes): SessionResource
    {
        $membre = $codes->echanger($request->validated('code'));

        if ($membre === null) {
            throw ErreurApi::une('ERR_INVALID_CREDENTIALS', null, 'Connexion GitHub expirée, recommencez.');
        }

        return $this->ouvrirLaSession($membre);
    }

    /** Les trois chemins (inscription, mot de passe, GitHub) finissent ici : une seule règle pour tous. */
    private function ouvrirLaSession(User $membre): SessionResource
    {
        // A2 : un compte suspendu n'ouvre jamais de session. Vérifié après le mot de passe ou le code : un
        // inconnu n'apprend rien. Couvre aussi un membre suspendu entre le retour de GitHub et l'échange.
        if ($membre->estSuspendu()) {
            throw ErreurApi::une('ERR_ACCOUNT_SUSPENDED', null, 'Ce compte est suspendu.');
        }

        // Le même événement que la connexion par formulaire : NoterDerniereConnexion note la date (A1).
        event(new Login('sanctum', $membre, remember: false));

        return new SessionResource($membre, $membre->createToken('application web')->plainTextToken);
    }
}
