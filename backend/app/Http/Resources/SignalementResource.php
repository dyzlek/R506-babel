<?php

namespace App\Http\Resources;

use App\Models\Signalement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Signalement du contrat, vu par celui qui l'a fait (V18). Le lien court est désigné par son slug :
 * c'est tout ce que l'application web en connaît.
 *
 * @mixin Signalement
 */
class SignalementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            // match (true) : prend la première branche dont la condition vaut true (un if/elseif plus court).
            // Un signalement vise exactement une chose : l'annotation, la collection, ou sinon le lien court.
            'cible' => match (true) {
                $this->annotation_id !== null => ['type' => 'annotation', 'id' => (string) $this->annotation_id],
                $this->collection_id !== null => ['type' => 'collection', 'id' => (string) $this->collection_id],
                default => ['type' => 'lien_court', 'id' => $this->lienCourt?->slug],
            },
            'motif' => $this->motif,
            'statut' => $this->statut->value,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
