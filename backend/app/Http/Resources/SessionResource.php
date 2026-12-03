<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Session du contrat : le jeton à envoyer dans « Authorization: Bearer … », et le membre connecté.
 *
 * @property-read User $resource
 */
class SessionResource extends JsonResource
{
    public function __construct(User $membre, private readonly string $jeton)
    {
        parent::__construct($membre);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            // Le jeton en clair, montré cette seule fois : la base n'en garde qu'une empreinte.
            'jeton' => $this->jeton,
            // Le front le renverra dans l'en-tête « Authorization: Bearer <jeton> ».
            'type' => 'Bearer',
            'utilisateur' => new UtilisateurResource($this->resource),
        ];
    }
}
