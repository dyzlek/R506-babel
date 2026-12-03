<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Http\Requests\Concerns\ModifieAuMoinsUnChamp;
use App\Rules\Texte;
use Illuminate\Foundation\Http\FormRequest;

/** M4 renommer, M5 rendre publique ou privée : seuls les champs envoyés changent. */
class ModifierCollectionRequest extends FormRequest
{
    use ModifieAuMoinsUnChamp; // refuse un PATCH vide (aucun champ envoyé)

    /** Le droit (c'est bien la sienne) est vérifié par CollectionPolicy. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'nom' => ['filled', 'string', 'max:'.Contrat::NOM_COLLECTION_MAX],
            'description' => ['nullable', new Texte(Contrat::DESCRIPTION_COLLECTION_MAX)],
            'est_publique' => ['filled', 'boolean:strict'],
        ];
    }
}
