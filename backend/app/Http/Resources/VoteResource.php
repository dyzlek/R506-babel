<?php

namespace App\Http\Resources;

use App\Models\Vote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Vote du contrat : un de mes votes (M7).
 *
 * @mixin Vote
 */
class VoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->adresse->designation(),
            'valeur' => $this->valeur,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
