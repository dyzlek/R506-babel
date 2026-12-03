<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * V17, règle 13 : un signalement vise UN contenu publié (annotation, collection ou lien court). Jamais une
 * page : on ne masque jamais une page, un texte choquant se bannit (A5). Un lien court se désigne par son
 * slug : c'est tout ce qu'un visiteur en connaît.
 *
 * Exemple de corps attendu : {"cible": {"type": "annotation", "id": "12"}, "motif": "Propos injurieux"}.
 */
class SignalerRequest extends FormRequest
{
    /** Tout le monde peut signaler, visiteurs compris. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // « cible.type » : le champ « type » à l'intérieur de l'objet « cible ».
        return [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', Rule::in(['annotation', 'collection', 'lien_court'])],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'max:'.Contrat::MOTIF_SIGNALEMENT_MAX],
        ];
    }
}
