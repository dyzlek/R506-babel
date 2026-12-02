<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** M7 : la valeur vaut 1 ou −1 (règle 10), rien d'autre. La page et sa bibliothèque sont dans l'URL. */
class VoterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // integer:strict : un vrai nombre JSON, pas le texte "1".
            'valeur' => ['required', 'integer:strict', Rule::in([1, -1])],
        ];
    }
}
