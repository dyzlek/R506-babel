<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * M10 : une confirmation, car la suppression est irréversible. Le mot de passe est vérifié ensuite dans le
 * contrôleur : faux, il donne 401 (contrat), alors qu'une règle de validation répondrait 422.
 *
 * Un compte venu de GitHub n'a pas de mot de passe (le contrat ne prévoit pas ce cas) : il confirme en
 * retapant son pseudo. Sans cela, il ne pourrait pas effacer ses données, ce que le RGPD exige.
 */
class SupprimerCompteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Les règles dépendent du membre : avec ou sans mot de passe.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var User $membre */
        $membre = $this->user();

        // Rule::in([$membre->pseudo]) : la valeur envoyée doit être exactement son pseudo.
        return $membre->password !== null
            ? ['mot_de_passe' => ['required', 'string']]
            : ['pseudo' => ['required', 'string', Rule::in([$membre->pseudo])]];
    }
}
