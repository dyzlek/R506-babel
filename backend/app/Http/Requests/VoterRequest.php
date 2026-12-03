<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * M7 : la valeur vaut 1 ou −1 (règle 10), rien d'autre. La page et sa bibliothèque sont dans l'URL.
 *
 * Une FormRequest a deux méthodes : authorize() (a-t-on le droit ? sinon 403) et rules() (les règles de
 * validation ; si l'une échoue, Laravel répond 422 sans appeler le contrôleur).
 */
class VoterRequest extends FormRequest
{
    /** Toujours permis ici : auth:sanctum sur le contrôleur a déjà vérifié qu'il y a un membre. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // integer:strict : un vrai nombre JSON, pas le texte "1".
            // Rule::in([1, -1]) : la valeur doit être l'une de celles-ci.
            'valeur' => ['required', 'integer:strict', Rule::in([1, -1])],
        ];
    }
}
