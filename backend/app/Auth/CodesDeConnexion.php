<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Le pont entre la connexion GitHub (redirections du navigateur, routes web) et l'API (jetons Bearer du contrat).
 *
 * Au retour de GitHub, on ne connaît le membre que côté serveur. Mettre son jeton Sanctum dans l'URL du front
 * le ferait traîner dans l'historique du navigateur et les journaux. On y met à la place un code :
 * - à usage unique (Cache::pull le lit et l'efface d'un coup : un code rejoué ne vaut plus rien) ;
 * - court (60 secondes) ;
 * - long et aléatoire (64 caractères, Str::random utilise random_bytes) ;
 * - rangé haché (SHA-256) : une fuite du cache ne donne pas de code utilisable.
 * C'est le principe du « code d'autorisation » d'OAuth, en plus simple : le front l'échange aussitôt contre
 * un jeton par POST /api/v1/app/auth/github.
 */
final class CodesDeConnexion
{
    public const DUREE_SECONDES = 60;

    public const LONGUEUR = 64;

    public function emettre(User $membre): string
    {
        $code = Str::random(self::LONGUEUR);
        Cache::put($this->cle($code), $membre->id, now()->addSeconds(self::DUREE_SECONDES));

        return $code;
    }

    /** Le membre du code, ou null si le code est inconnu, expiré ou déjà utilisé. */
    public function echanger(string $code): ?User
    {
        $id = Cache::pull($this->cle($code));

        return is_int($id) ? User::query()->find($id) : null;
    }

    private function cle(string $code): string
    {
        return 'connexion-github:'.hash('sha256', $code);
    }
}
