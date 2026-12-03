<?php

namespace App\Http\Requests;

use App\Exceptions\ErreurApi;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Une recherche (V4, V5, B2) : { "texte": "…", "mode": "exact" | "bruit" | "page" }.
 *
 * Ici, le contrat veut UNE seule erreur, dans cet ordre : mode, texte vide, longueur. On vérifie donc le mode
 * d'abord ; les deux autres se décident après la normalisation, et c'est le moteur qui les signale.
 */
class ChercherTexteRequest extends FormRequest
{
    /** Tout le monde peut chercher. Sans « true », Laravel répondrait 403. */
    public function authorize(): bool
    {
        return true;
    }

    /** Absent, d'un autre type ou mal écrit (« Exact ») : même code. Le moteur fait aussi attention à la casse. */
    protected function prepareForValidation(): void
    {
        // Moteur::MODES = ['exact', 'bruit', 'page'] ; true : comparaison stricte.
        if (! in_array($this->input('mode'), Moteur::MODES, true)) {
            throw ErreurApi::une('ERR_UNKNOWN_MODE', 'mode', 'Le mode doit être exact, bruit ou page.');
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            // Pas « required » : il refuserait un texte fait d'espaces, or une page de 3 200 espaces existe et
            // se cherche en mode page. Un texte absent ou null vaut un texte vide : ERR_EMPTY_QUERY.
            'texte' => ['nullable', 'string'],
        ];
    }

    /** Le texte à chercher ('' s'il est absent). */
    public function texte(): string
    {
        return $this->validated('texte') ?? '';
    }

    /** Le mode, déjà contrôlé dans prepareForValidation(). */
    public function mode(): string
    {
        return (string) $this->input('mode');
    }
}
