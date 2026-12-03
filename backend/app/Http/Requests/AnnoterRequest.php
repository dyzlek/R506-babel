<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Http\Requests\Concerns\DesigneUnePage;
use Illuminate\Foundation\Http\FormRequest;

/** M6 : annoter une page, d'ici ou d'ailleurs, en public ou en privé. */
class AnnoterRequest extends FormRequest
{
    use DesigneUnePage; // apporte reglesDeLaPage() : « adresse » et « bibliotheque »

    /** Tout membre connecté peut annoter : auth:sanctum suffit (seuls les membres annotent). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->reglesDeLaPage(),
            // Règle 9. « max » compte les caractères, pas les octets : un « é » compte pour un.
            'contenu' => ['required', 'string', 'max:'.Contrat::ANNOTATION_MAX],
            // Pas de valeur par défaut : publique ou privée est un choix explicite du membre.
            'est_publique' => ['required', 'boolean:strict'],
        ];
    }
}
