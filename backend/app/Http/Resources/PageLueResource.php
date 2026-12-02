<?php

namespace App\Http\Resources;

use App\Babel\ContextePage;
use App\Models\Adresse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma PageLue du contrat : le texte de la page et, en une seule réponse, tout ce que l'application web
 * affiche autour.
 *
 * @property-read ContextePage $resource
 */
class PageLueResource extends JsonResource
{
    public function __construct(ContextePage $contexte, private readonly string $texte)
    {
        parent::__construct($contexte);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $marquePage = $this->resource->marquePage();

        return [
            'bibliotheque' => $this->resource->bibliotheque->identifiant,
            'adresse' => $this->resource->adresse,
            'adresse_livre' => Adresse::livreDe($this->resource->adresse),
            'texte' => $this->texte,
            'score' => $this->resource->score(),
            'mon_vote' => $this->resource->monVote(),
            'marque_page' => $marquePage === null ? null : [
                'id' => (string) $marquePage->id,
                'titre' => $marquePage->titre,
            ],
            'annotations' => AnnotationResource::collection($this->resource->annotations()),
        ];
    }
}
