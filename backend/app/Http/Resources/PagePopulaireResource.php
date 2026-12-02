<?php

namespace App\Http\Resources;

use App\Models\Adresse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma PagePopulaire du contrat (B4) : un total anonyme, ni qui a voté, ni qui garde la page.
 *
 * @mixin Adresse
 */
class PagePopulaireResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->designation(),
            'score' => $this->score(),
        ];
    }
}
