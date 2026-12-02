<?php

namespace App\Http\Resources;

use App\Babel\PageDesignee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma PageDesignee du contrat : une page et la bibliothèque où la lire, sans son texte.
 *
 * @property-read PageDesignee $resource
 */
class PageDesigneeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->resource->bibliotheque,
            'adresse' => $this->resource->adresse,
        ];
    }
}
