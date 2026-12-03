<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Utilisateur du contrat : le membre connecté, et lui seul. Jamais le modèle brut : le mot de passe
 * haché, les secrets de double authentification ou suspendu_le n'ont rien à faire dans une réponse.
 *
 * @mixin User
 */
class UtilisateurResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, // tous les identifiants sont des chaînes dans le contrat
            'pseudo' => $this->pseudo,
            // Ni mot de passe, ni github_id, ni suspension : une Resource ne montre que ce qu'on choisit.
            'email' => $this->email,
            'role' => $this->role->value,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
