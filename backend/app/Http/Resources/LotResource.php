<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Un lot d'une liste, sous la forme commune : { lot, taille, total, elements }. La pagination de Laravel
 * répond { data, links, meta } : on garde son calcul (un COUNT et un LIMIT), pas son format.
 *
 * Usage : new LotResource($requete->paginate($request->taille(), page: $request->lot()), VoteResource::class)
 *
 * @property-read LengthAwarePaginator<int, covariant Model> $resource
 */
class LotResource extends JsonResource
{
    /**
     * @param  LengthAwarePaginator<int, covariant Model>  $lot
     * @param  class-string<JsonResource>  $element  la Resource de chaque élément
     */
    public function __construct(LengthAwarePaginator $lot, private readonly string $element)
    {
        parent::__construct($lot);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'lot' => $this->resource->currentPage(),
            'taille' => $this->resource->perPage(),
            'total' => $this->resource->total(),
            'elements' => $this->element::collection($this->resource->getCollection()),
        ];
    }
}
