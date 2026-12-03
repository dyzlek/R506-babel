<?php

namespace App\Http\Resources;

use App\Models\Adresse;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une de mes collections (M4, M5) : ResumeMaCollection dans la liste, MaCollection (avec « pages ») ailleurs.
 * Contrairement au public, son auteur voit toutes les pages, y compris celles que le public ne voit pas
 * (« masquee »).
 *
 * @mixin Collection
 *
 * @property int|null $pages_count
 */
class CollectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_publique' => $this->est_publique,
            // Le membre doit savoir qu'un administrateur l'a masquée (règle 14), sans en voir le détail.
            'masquee' => $this->masque_le !== null,
            // Comptées en SQL dans une liste (withCount), ou sur les pages déjà chargées ailleurs.
            'nombre_pages' => $this->relationLoaded('pages') ? $this->pages->count() : (int) $this->pages_count,
            'cree_le' => $this->created_at?->toIso8601String(),
            'maj_le' => $this->updated_at?->toIso8601String(),
            // whenLoaded : seulement si les pages sont déjà chargées (pas de requête cachée). Voir CollectionPubliqueResource.
            'pages' => $this->whenLoaded('pages', fn () => $this->pages->map(fn (Adresse $page) => [
                'position' => $page->rangement->position,
                ...$page->designation(),
                'masquee' => $page->texte_banni_id !== null,
                'a_convertir' => $page->rangement->a_convertir,
            ])),
        ];
    }
}
