<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use Illuminate\Foundation\Http\FormRequest;

/**
 * M4 : la liste complète des pages, dans le nouvel ordre. Réordonner, retirer ou dédoubler une page, c'est
 * renvoyer la liste voulue : un seul appel, et jamais de trou ni de doublon de position.
 *
 * Exemple : {"pages": [{"adresse": "0-w1-s1-v1:2"}, {"adresse": "0-w1-s1-v1:1", "bibliotheque": "alban-babel"}]}
 */
class RangerPagesRequest extends FormRequest
{
    /** Au-delà, une seule requête serait trop lourde (choix à nous, le contrat ne fixe pas de limite). */
    public const MAX_PAGES = 500;

    /** Le droit (c'est bien sa collection) est vérifié par CollectionPolicy. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // present : une liste vide est permise (vider la collection), un champ absent ne l'est pas.
            'pages' => ['present', 'array', 'list', 'max:'.self::MAX_PAGES],
            'pages.*' => ['array'],                       // chaque élément est un objet
            'pages.*.adresse' => ['present', 'string'], // F5 ensuite, dans App\Babel\Designation
            'pages.*.bibliotheque' => ['nullable', 'string', 'regex:'.Contrat::IDENTIFIANT],
        ];
    }
}
