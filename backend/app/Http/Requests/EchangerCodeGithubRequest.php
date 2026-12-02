<?php

namespace App\Http\Requests;

use App\Auth\CodesDeConnexion;
use Illuminate\Foundation\Http\FormRequest;

/** Le code à usage unique remis au front au retour de GitHub. */
class EchangerCodeGithubRequest extends FormRequest
{
    /** Route ouverte à tous : c'est le code qui décide. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:'.CodesDeConnexion::LONGUEUR],
        ];
    }
}
