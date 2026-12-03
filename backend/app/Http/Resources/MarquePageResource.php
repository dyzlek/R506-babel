<?php

namespace App\Http\Resources;

use App\Models\MarquePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma MarquePage du contrat (M2, M3). Rien sur le membre : on ne voit que les siens.
 *
 * @mixin MarquePage
 */
class MarquePageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            ...$this->adresse->designation(),
            'titre' => $this->titre,
            // Vrai pour un marque-page importé qui désigne encore l'ancienne bibliothèque (M12).
            'a_convertir' => $this->a_convertir,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
