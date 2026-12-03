<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Http\Requests\Concerns\DesigneUnePage;
use App\Rules\Texte;
use Illuminate\Foundation\Http\FormRequest;

/** M2 · M13 : garder une page, d'ici ou d'ailleurs, avec un titre facultatif. */
class GarderMarquePageRequest extends FormRequest
{
    // Le trait apporte reglesDeLaPage() : les règles communes « adresse » + « bibliotheque ».
    use DesigneUnePage;

    /** Tout membre connecté peut garder une page : auth:sanctum suffit. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->reglesDeLaPage(),
            'titre' => ['nullable', new Texte(Contrat::TITRE_MARQUE_PAGE_MAX)],
        ];
    }
}
