<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Http\Requests\Concerns\ModifieAuMoinsUnChamp;
use Illuminate\Foundation\Http\FormRequest;

/** M6 : changer le texte ou la visibilité. La page annotée ne change pas (on supprime, puis on recrée). */
class ModifierAnnotationRequest extends FormRequest
{
    // Le trait ajoute la vérification « au moins un champ envoyé » (voir Concerns/ModifieAuMoinsUnChamp.php).
    use ModifieAuMoinsUnChamp;

    /** Le droit (c'est bien la sienne) est vérifié par AnnotationPolicy. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // filled : le champ peut manquer, mais s'il est envoyé, il ne peut pas être vide.
        return [
            'contenu' => ['filled', 'string', 'max:'.Contrat::ANNOTATION_MAX],
            'est_publique' => ['filled', 'boolean:strict'],
        ];
    }
}
