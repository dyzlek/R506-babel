<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Rules\Texte;
use Illuminate\Foundation\Http\FormRequest;

/** M4, M5 : une collection naît vide, privée si rien n'est précisé. Les pages s'ajoutent ensuite. */
class CreerCollectionRequest extends FormRequest
{
    /** Tout membre connecté peut créer une collection : auth:sanctum suffit. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // max:100 : 100 caractères au plus (la limite vient de Contrat, pas d'un nombre recopié).
            'nom' => ['required', 'string', 'max:'.Contrat::NOM_COLLECTION_MAX],
            'description' => ['nullable', new Texte(Contrat::DESCRIPTION_COLLECTION_MAX)],
            // boolean:strict : true ou false, pas 1, "1" ou "0".
            'est_publique' => ['sometimes', 'boolean:strict'],
        ];
    }
}
