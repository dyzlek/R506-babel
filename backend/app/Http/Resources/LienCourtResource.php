<?php

namespace App\Http\Resources;

use App\Models\LienCourt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma LienCourt du contrat : le lien tel que son auteur le voit (création, « mes liens »). Ce que reçoit
 * celui qui l'ouvre est dans LienCourtOuvertResource.
 *
 * @mixin LienCourt
 */
class LienCourtResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            // Pas d'adresse : le lien vise une collection, on ne donne que son id. Sinon : une page ou un livre.
            'cible' => $this->adresse === null
                ? ['type' => 'collection', 'id' => (string) $this->collection_id]
                : [
                    'type' => 'adresse',
                    ...$this->adresse->designation(),
                    'niveau' => $this->adresse->estUnLivre() ? 'livre' : 'page',
                ],
            'passage' => $this->passage,
            'visites' => $this->visites,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
