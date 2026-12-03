<?php

namespace App\Http\Resources;

use App\Models\LienCourt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma LienCourtOuvert du contrat (V12) : tout ce qu'il faut pour afficher la cible, sans rien deviner.
 * - une page ou un livre : « adresse_a_ouvrir » est la page elle-même, ou la page 1 du livre (règle 4) ;
 * - une collection : renvoyée entière, avec seulement les pages montrées au public.
 * Ni l'auteur ni le nombre de visites : le lien est public, ces informations restent à son auteur.
 *
 * @mixin LienCourt
 */
class LienCourtOuvertResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $adresse = $this->adresse;

        return [
            'slug' => $this->slug,
            // Pas d'adresse : le lien vise une collection. Sinon : une page ou un livre.
            'cible' => $adresse === null
                ? ['type' => 'collection', 'collection' => new CollectionPubliqueResource($this->collection)]
                : [
                    'type' => 'adresse',
                    ...$adresse->designation(),
                    'niveau' => $adresse->estUnLivre() ? 'livre' : 'page',
                    // « . » colle deux textes : un livre « …-v3 » devient « …-v3:1 » (sa première page).
                    'adresse_a_ouvrir' => $adresse->ecriture().($adresse->estUnLivre() ? ':1' : ''),
                ],
            'passage' => $this->passage,
            'expire_le' => $this->expire_le?->toIso8601String(),
        ];
    }
}
