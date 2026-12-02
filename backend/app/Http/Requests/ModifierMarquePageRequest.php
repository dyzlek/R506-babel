<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Rules\Texte;
use Illuminate\Foundation\Http\FormRequest;

/** Renommer un marque-page. « titre » est obligatoire, mais peut valoir null : c'est ainsi qu'on le retire. */
class ModifierMarquePageRequest extends FormRequest
{
    /** Le droit (c'est bien le sien) est vérifié par MarquePagePolicy. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'titre' => ['present', 'nullable', new Texte(Contrat::TITRE_MARQUE_PAGE_MAX)],
        ];
    }
}
