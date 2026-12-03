<?php

namespace App\Http\Resources;

use App\Models\Adresse;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une collection publique vue par tout le monde (V13, B3) : ResumeCollection dans une liste, Collection (avec
 * « pages ») dans le détail et dans un lien court ouvert. L'auteur n'est pas publié, et les pages viennent de
 * pagesMontrees() : celles qui contiennent un texte banni appliqué ne sont ni montrées ni comptées.
 *
 * @mixin Collection
 *
 * @property int|null $pages_montrees_count
 */
class CollectionPubliqueResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            // Comptées en SQL dans une liste (withCount), ou sur les pages déjà chargées dans le détail.
            'nombre_pages' => $this->relationLoaded('pagesMontrees')
                ? $this->pagesMontrees->count()
                : (int) $this->pages_montrees_count,
            'maj_le' => $this->updated_at?->toIso8601String(),
            // whenLoaded : le champ n'apparaît que si les pages ont été chargées avant (with / load). Sinon il est
            // absent du JSON, et surtout aucune requête SQL cachée n'est lancée (pas de N+1).
            // map : transforme chaque page en tableau ; fn () => … est une fonction courte (fonction fléchée).
            'pages' => $this->whenLoaded('pagesMontrees', fn () => $this->pagesMontrees->map(fn (Adresse $page) => [
                // rangement : la ligne de la table pivot collection_pages (la position de la page dans la collection).
                'position' => $page->rangement->position,
                ...$page->designation(),
            ])),
        ];
    }
}
