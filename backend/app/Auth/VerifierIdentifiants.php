<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * M1 : le compte qui correspond à cet email et à ce mot de passe, ou null.
 *
 * Utilisée par la connexion de l'API (POST /api/v1/app/auth/connexion), qui décide ensuite quoi dire
 * d'un compte suspendu. Le back-office Filament a sa propre connexion, sur la même table users.
 */
final class VerifierIdentifiants
{
    public function __invoke(string $email, string $motDePasse): ?User
    {
        // L'email est rangé en minuscules (inscription, import, GitHub) : on cherche pareil.
        // first() : la première ligne trouvée, ou null s'il n'y en a aucune.
        $user = User::query()->where('email', Str::lower($email))->first();

        // Hash::check compare au hachage stocké ; on ne lit jamais le mot de passe en clair.
        // Utilisateur inconnu ou mauvais mot de passe : même réponse (null), pour ne pas révéler
        // quels emails ont un compte.
        // password nul : compte venu par GitHub, sans mot de passe (issue #4).
        if ($user === null || $user->password === null || ! Hash::check($motDePasse, $user->password)) {
            return null;
        }

        return $user;
    }
}
