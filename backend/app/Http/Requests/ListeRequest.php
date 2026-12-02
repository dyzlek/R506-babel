<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Les paramètres de toutes les listes : « lot » (à partir de 1) et « taille » (1 à 50, 20 par défaut).
 * Mal écrits ou hors limites, ils sont refusés (422), pas corrigés en silence.
 */
class ListeRequest extends FormRequest
{
    /** Liste publique, ou protégée par auth:sanctum sur le contrôleur. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // « sometimes » : le paramètre peut manquer ; « required » : écrit, il ne peut pas être vide (?lot=).
            // Le maximum évite qu'un lot gigantesque dépasse les entiers de PHP dans le calcul de l'OFFSET SQL.
            'lot' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.intdiv(PHP_INT_MAX, Contrat::TAILLE_LOT_MAX)],
            'taille' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Contrat::TAILLE_LOT_MAX],
        ];
    }

    public function lot(): int
    {
        return (int) $this->validated('lot', 1);
    }

    public function taille(): int
    {
        return (int) $this->validated('taille', Contrat::TAILLE_LOT);
    }
}
