<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * M1. Seule la présence des champs est vérifiée : un email mal écrit n'a pas de compte, il reçoit le même
 * 401 qu'un mot de passe faux.
 */
class ConnexionRequest extends FormRequest
{
    /** Route ouverte à tous : c'est le mot de passe qui décide. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        // required : le champ doit être présent et non vide ; string : ce doit être un texte.
        return [
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ];
    }
}
