<?php

namespace App\Http\Requests\Concerns;

use App\Exceptions\ErreurApi;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pour les PATCH : seuls les champs envoyés changent, mais il en faut au moins un (« minProperties: 1 » dans
 * le contrat). Les règles de ces requêtes commencent par « filled » : le champ peut manquer, mais s'il est
 * là, il n'est pas vide.
 *
 * Un trait est un morceau de code partagé : une FormRequest écrit « use ModifieAuMoinsUnChamp; » et reçoit
 * cette méthode comme si elle l'avait écrite elle-même.
 *
 * @phpstan-require-extends FormRequest
 */
trait ModifieAuMoinsUnChamp
{
    /** Laravel appelle prepareForValidation() juste avant d'appliquer les règles de rules(). */
    protected function prepareForValidation(): void
    {
        // hasAny([...]) : vrai si la requête contient au moins un de ces champs.
        // array_keys($this->rules()) : les noms des champs prévus par la FormRequest.
        if (! $this->hasAny(array_keys($this->rules()))) {
            throw ErreurApi::parametre(null, 'Envoyez au moins un champ à modifier.');
        }
    }
}
