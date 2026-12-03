<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /lectures (B1) : { "adresses": [ … ] }, de 1 à 50 adresses écrites en chaîne. Seule la FORME de la liste
 * se valide ici ; chaque adresse est jugée à part par F5 (une adresse refusée n'empêche pas les autres).
 */
class LirePagesRequest extends FormRequest
{
    /** Porte réseau : ouverte à tous en lecture. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // list : une liste JSON [ … ] (pas un objet) ; min:1 et max:50 : sa taille.
            'adresses' => ['required', 'array', 'list', 'min:1', 'max:'.Contrat::LECTURES_MAX],
            // « adresses.* » : chaque élément de la liste doit être un texte.
            'adresses.*' => ['string'],
        ];
    }

    /** @return list<string> */
    public function adresses(): array
    {
        return $this->validated('adresses');
    }
}
