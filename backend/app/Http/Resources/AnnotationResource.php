<?php

namespace App\Http\Resources;

use App\Models\Annotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Annotation du contrat, partout où une annotation est montrée (M6, V14). De l'auteur, seulement son
 * pseudo. « est_a_moi » dit à l'application web si elle peut proposer de la modifier ; la vraie protection
 * reste AnnotationPolicy.
 *
 * @mixin Annotation
 */
class AnnotationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            ...$this->adresse->designation(),
            'contenu' => $this->contenu,
            'est_publique' => $this->est_publique,
            // Règles 14 et 18 : masquée par un administrateur, ou page qui contient un texte banni appliqué.
            'masquee' => $this->masque_le !== null || $this->adresse->texte_banni_id !== null,
            'a_convertir' => $this->a_convertir,
            'auteur' => ['pseudo' => $this->user->pseudo],
            // user('sanctum') : la page se lit aussi sans compte, le membre n'est donc pas toujours connu.
            'est_a_moi' => $this->user->is($request->user('sanctum')),
            'cree_le' => $this->created_at?->toIso8601String(),
            'maj_le' => $this->updated_at?->toIso8601String(),
        ];
    }
}
