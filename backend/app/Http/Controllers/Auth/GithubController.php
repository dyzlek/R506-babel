<?php

namespace App\Http\Controllers\Auth;

use App\Auth\CodesDeConnexion;
use App\Babel\Contrat;
use App\Http\Controllers\Controller;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * « Se connecter avec GitHub » (issue #4), en plus de l'email et du mot de passe (V19, M1).
 *
 * Flux par code d'autorisation : redirect() envoie le navigateur chez GitHub avec un state rangé
 * en session ; callback() vérifie ce state (Socialite le fait), échange le code contre un jeton de
 * serveur à serveur (le secret ne passe jamais par le navigateur), lit le profil, puis remet au front un code
 * à usage unique qu'il échange contre un jeton Sanctum (CodesDeConnexion). Le jeton GitHub n'est pas gardé :
 * donnée non stockée = donnée qui ne fuit pas.
 *
 * Routes dans routes/web.php : elles ont besoin de la session pour le state. Jamais ->stateless().
 * On renvoie toujours vers config('app.frontend_url'), jamais vers une adresse lue dans la requête
 * (sinon : redirection ouverte).
 */
class GithubController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        // user:email : GitHub ne donne l'email principal que si on demande ce droit (Socialite l'ajoute déjà).
        return Socialite::driver('github')->redirect();
    }

    public function callback(CodesDeConnexion $codes): RedirectResponse
    {
        try {
            $profil = Socialite::driver('github')->user();
        } catch (InvalidStateException $e) {
            // State absent ou différent : retour falsifié, ou session expirée entre l'aller et le retour.
            return $this->echec('ERR_OAUTH_STATE');
        } catch (Throwable $e) {
            // Refus de l'utilisateur, GitHub en panne, code déjà utilisé… Détail dans les logs, jamais à l'écran.
            report($e);

            return $this->echec('ERR_OAUTH_FAILED');
        }

        // Rapprochement par l'identifiant GitHub, stable, jamais par l'email (qui peut changer).
        $user = User::query()->where('github_id', (string) $profil->getId())->first() ?? $this->inscrire($profil);

        if (is_string($user)) {
            return $this->echec($user);
        }
        // Même règle que la connexion par mot de passe.
        if ($user->estSuspendu()) {
            return $this->echec('ERR_ACCOUNT_SUSPENDED');
        }

        // L'API ne connaît que les jetons Bearer (contrat) : pas de session ici. Le front reçoit un code à usage
        // unique (60 s) et l'échange aussitôt contre un jeton (POST /api/v1/app/auth/github). Le code est dans le
        // fragment (#) : le navigateur ne l'envoie à aucun serveur, il ne finit ni dans un journal ni dans un Referer.
        return redirect()->away(config('app.frontend_url').'/connexion/github#code='.$codes->emettre($user));
    }

    /**
     * Première connexion avec GitHub : crée le membre, ou renvoie le code d'erreur qui l'en empêche.
     */
    private function inscrire(SocialiteUser $profil): User|string
    {
        $email = $profil->getEmail();
        if ($email === null) {
            return 'ERR_OAUTH_NO_EMAIL';
        }

        // Pas de rapprochement par email : nos emails ne sont jamais vérifiés (vérification écartée
        // par le CDC), donc rien ne prouve que le compte local appartient à la personne GitHub.
        // On refuse, et le membre se connecte avec son mot de passe.
        if (User::query()->where('email', Str::lower($email))->exists()) {
            return 'ERR_OAUTH_EMAIL_TAKEN';
        }

        // Même règle que l'inscription par formulaire (A8).
        if (! Reglage::inscriptionsOuvertes()) {
            return 'ERR_REGISTRATION_CLOSED';
        }

        $user = new User;
        $user->pseudo = $this->pseudoLibre((string) ($profil->getNickname() ?? 'membre'));
        $user->email = Str::lower($email);
        // Colonne sensible, affectée à la main, jamais par #[Fillable].
        $user->github_id = (string) $profil->getId();
        $user->save();

        return $user;
    }

    /**
     * Le pseudo GitHub s'il est libre, sinon suivi d'un nombre. Un pseudo GitHub va jusqu'à 39 caractères,
     * le contrat s'arrête à 30 : on garde de la place pour le nombre (« - » et 5 chiffres).
     */
    private function pseudoLibre(string $souhaite): string
    {
        $pseudo = Str::limit($souhaite, Contrat::PSEUDO_MAX, '');
        $base = Str::limit($souhaite, Contrat::PSEUDO_MAX - 6, '');

        while (User::query()->where('pseudo', $pseudo)->exists()) {
            $pseudo = $base.'-'.random_int(1, 99999);
        }

        return $pseudo;
    }

    /**
     * Retour au front avec un code court ; le front affiche le message. Codes à nous : le contrat ne prévoit pas GitHub.
     */
    private function echec(string $code): RedirectResponse
    {
        return redirect()->away(config('app.frontend_url').'/connexion?erreur='.$code);
    }
}
