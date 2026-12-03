<?php

namespace App\Http\Resources;

use App\Babel\ResultatRecherche;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma ResultatRecherche du contrat, sur les deux portes. « texte_normalise » montre ce qui a réellement été
 * cherché (V6).
 *
 * @property-read ResultatRecherche $resource
 */
class RechercheResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->resource->bibliotheque,
            // Le texte après F3 (minuscules, sans accents…) : c'est lui qui a été cherché, pas celui tapé.
            'texte_normalise' => $this->resource->texte,
            'mode' => $this->resource->mode,
            'adresse' => $this->resource->adresse,
        ];
    }
}
