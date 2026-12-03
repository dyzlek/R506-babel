<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Les paramètres de toutes les listes : « lot » (à partir de 1) et « taille » (1 à 50, 20 par défaut).
 * Mal écrits ou hors limites, ils sont refusés (422), pas corrigés en silence.
 *
 * Exemple : GET /api/v1/collections?lot=2&taille=10 → la 2e « page » de résultats, 10 collections par lot.
 * Plusieurs FormRequest héritent de celle-ci (MarquePagesRequest…) pour ajouter leurs propres filtres.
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

    /** Le numéro de lot demandé, 1 par défaut. */
    public function lot(): int
    {
        return (int) $this->validated('lot', 1); // validated('lot', 1) : la valeur validée, ou 1 si absente
    }

    /** La taille d'un lot, 20 par défaut. */
    public function taille(): int
    {
        return (int) $this->validated('taille', Contrat::TAILLE_LOT);
    }
}
