<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Rules\DateHeure;
use App\Rules\Texte;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * V11 : une cible (une page, un livre ou une collection), un passage et une date d'expiration facultatifs.
 * La forme seulement : la cible, le passage et la durée sont vérifiés dans le contrôleur. La base et le
 * modèle LienCourt tiennent aussi la règle 11 (une seule cible, un passage seulement avec une adresse).
 *
 * Deux exemples de corps :
 * - {"cible": {"type": "adresse", "adresse": "0-w1-s1-v1:1"}, "passage": "abc"}
 * - {"cible": {"type": "collection", "id": "7"}}
 */
class CreerLienCourtRequest extends FormRequest
{
    /** Tout le monde peut créer un lien court, visiteurs compris (décision 10 du CDC). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', Rule::in(['adresse', 'collection'])],
            // exclude_unless : pour une collection, « adresse » ne sert pas, on ne la regarde pas (et l'inverse).
            'cible.adresse' => ['exclude_unless:cible.type,adresse', 'present', 'string'],
            'cible.bibliotheque' => ['exclude_unless:cible.type,adresse', 'nullable', 'string', 'regex:'.Contrat::IDENTIFIANT],
            'cible.id' => ['exclude_unless:cible.type,collection', 'required', 'string'],
            // Vide, il n'y aurait rien à surligner. Plus long qu'une page, il ne peut pas y figurer.
            // Le motif n'accepte que les 29 symboles du moteur (minuscules, espace, virgule, point).
            'passage' => ['nullable', new Texte(max: Moteur::LONGUEUR_PAGE, min: 1), 'regex:/\A[a-z ,.]+\z/'],
            'expire_le' => ['nullable', new DateHeure],
        ];
    }

    /**
     * Des messages d'erreur à nous, pour les règles dont le message par défaut serait obscur.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passage.regex' => 'Le passage ne contient que des lettres minuscules sans accent, des espaces, des virgules et des points.',
        ];
    }
}
