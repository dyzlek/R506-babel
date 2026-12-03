<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DesigneUnePage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * M4 · M13 : ranger une page, d'ici ou d'ailleurs, dans une collection. Sans « position », elle va à la fin.
 * La position la plus grande permise dépend de la collection : elle est vérifiée dans le contrôleur.
 */
class AjouterPageRequest extends FormRequest
{
    use DesigneUnePage; // apporte reglesDeLaPage() : « adresse » et « bibliotheque »

    /** Le droit (c'est bien sa collection) est vérifié par CollectionPolicy. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->reglesDeLaPage(),
            // filled : facultatif, mais pas vide s'il est envoyé ; min:1 : au moins 1.
            'position' => ['filled', 'integer:strict', 'min:1'],
        ];
    }
}
