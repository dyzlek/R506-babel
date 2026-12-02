<?php

namespace App\Http\Resources;

use App\Babel\ContextePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma EtatVote du contrat : mon vote et le score de la page, juste après avoir voté ou retiré son vote.
 *
 * @property-read ContextePage $resource
 */
class EtatVoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->resource->bibliotheque->identifiant,
            'adresse' => $this->resource->adresse,
            'mon_vote' => $this->resource->monVote(),
            'score' => $this->resource->score(),
        ];
    }
}
