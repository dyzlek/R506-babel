<?php

namespace App\Http\Resources;

use App\Babel\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Page du contrat : ce que les autres bibliothèques lisent (B1).
 *
 * @property-read Page $resource
 */
class PageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->resource->bibliotheque,
            'adresse' => $this->resource->adresse,
            // Les 3 200 caractères rendus par le moteur ; jamais enregistrés en base.
            'texte' => $this->resource->texte,
        ];
    }
}
