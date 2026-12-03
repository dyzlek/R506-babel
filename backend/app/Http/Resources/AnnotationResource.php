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
    /**
     * Une Resource transforme un objet PHP en tableau, que Laravel envoie en JSON. C'est ici, et seulement
     * ici, que se décide le nom de chaque champ : renommer une clé casserait le contrat.
     *
     * Le « @mixin Annotation » plus haut dit à l'éditeur et à PHPStan que $this->contenu, $this->user…
     * existent : la Resource transmet ces accès au modèle qu'elle enveloppe.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // (string) : le contrat veut tous les identifiants en texte, la base les range en nombres.
            'id' => (string) $this->id,
            // « ... » étale le tableau ['bibliotheque' => …, 'adresse' => …] dans celui-ci (spread).
            ...$this->adresse->designation(),
            'contenu' => $this->contenu,
            'est_publique' => $this->est_publique,
            // Règles 14 et 18 : masquée par un administrateur, ou page qui contient un texte banni appliqué.
            'masquee' => $this->masque_le !== null || $this->adresse->texte_banni_id !== null,
            'a_convertir' => $this->a_convertir,
            'auteur' => ['pseudo' => $this->user->pseudo],
            // user('sanctum') : la page se lit aussi sans compte, le membre n'est donc pas toujours connu.
            'est_a_moi' => $this->user->is($request->user('sanctum')),
            // ?-> : si la date est null, donne null au lieu de planter. Format ISO 8601 : 2026-12-03T10:00:00+00:00.
            'cree_le' => $this->created_at?->toIso8601String(),
            'maj_le' => $this->updated_at?->toIso8601String(),
        ];
    }
}
