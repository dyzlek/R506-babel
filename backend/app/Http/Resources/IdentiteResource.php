<?php

namespace App\Http\Resources;

use App\Babel\Contrat;
use App\Babel\Identite;
use Babel\Moteur\Moteur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Identite du contrat (B6). La plateforme et les pairs la lisent, et gardent l'empreinte pour repérer
 * un changement de clé (A9) : renommer un champ casserait le réseau.
 *
 * @property-read Identite $resource
 */
class IdentiteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'identifiant' => $this->resource->identifiant,
            'nom' => $this->resource->nom,
            'description' => $this->resource->description,
            // Jamais la clé elle-même : seulement son empreinte (F8), qui ne permet pas de la retrouver.
            'empreinte_cle' => $this->resource->empreinte,
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => Contrat::VERSION,
            'application_web' => $this->resource->applicationWeb,
        ];
    }
}
