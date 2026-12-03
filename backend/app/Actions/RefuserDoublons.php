<?php

namespace App\Actions;

use App\Exceptions\ErreurApi;
use App\Models\User;

/**
 * Pseudo ou email déjà pris (V19, M9) : 409 ERR_ALREADY_EXISTS, « champ » dit sur quoi porte le doublon.
 *
 * Pas une règle « unique » dans la FormRequest : une règle de validation répond toujours 422, alors que le
 * contrat veut un 409 (la requête est bien formée, c'est l'état de la base qui la refuse). Utilisée à
 * l'inscription et à la modification du profil.
 */
final class RefuserDoublons
{
    private const MESSAGES = [
        'pseudo' => 'Ce pseudo est déjà pris.',
        'email' => 'Cet email a déjà un compte.',
    ];

    /**
     * @param  array<string, mixed>  $champs  seuls « pseudo » et « email » sont regardés
     * @param  User|null  $sauf  le membre qui modifie son profil : garder son propre pseudo n'est pas un doublon
     */
    // __invoke : l'objet s'appelle comme une fonction : app(RefuserDoublons::class)($champs, $membre).
    public function __invoke(array $champs, ?User $sauf = null): void
    {
        $erreurs = [];
        foreach (self::MESSAGES as $champ => $message) {
            if (! isset($champs[$champ])) {
                continue;
            }

            $pris = User::query()
                ->where($champ, $champs[$champ])
                // when(condition, fn) : n'ajoute le filtre que si la condition est vraie (sinon, rien).
                ->when($sauf !== null, fn ($query) => $query->whereKeyNot($sauf?->id))
                ->exists();

            if ($pris) {
                // $liste[] = … ajoute un élément au bout de la liste.
                $erreurs[] = ['code' => 'ERR_ALREADY_EXISTS', 'champ' => $champ, 'message' => $message];
            }
        }

        if ($erreurs !== []) {
            throw new ErreurApi($erreurs);
        }
    }
}
