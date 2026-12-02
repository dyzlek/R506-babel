<?php

namespace App\Http\Requests\Concerns;

use App\Exceptions\ErreurApi;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pour les PATCH : seuls les champs envoyés changent, mais il en faut au moins un (« minProperties: 1 » dans
 * le contrat). Les règles de ces requêtes commencent par « filled » : le champ peut manquer, mais s'il est
 * là, il n'est pas vide.
 *
 * @phpstan-require-extends FormRequest
 */
trait ModifieAuMoinsUnChamp
{
    protected function prepareForValidation(): void
    {
        if (! $this->hasAny(array_keys($this->rules()))) {
            throw ErreurApi::parametre(null, 'Envoyez au moins un champ à modifier.');
        }
    }
}
