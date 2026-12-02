<?php

namespace App\Http\Requests\Concerns;

use App\Babel\Contrat;
use App\Babel\Validateur;
use App\Exceptions\ErreurApi;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Pour les requêtes qui portent une page : « adresse », et « bibliotheque » si elle est ailleurs (M13).
 * La FormRequest regarde la forme ; App\Babel\Designation vérifie ensuite l'adresse (F5) et la bibliothèque.
 *
 * @phpstan-require-extends FormRequest
 */
trait DesigneUnePage
{
    /** @return array<string, list<string>> */
    protected function reglesDeLaPage(): array
    {
        return [
            // « present » et pas « required » : une adresse vide doit arriver jusqu'à F5, qui la refuse avec
            // le code du contrat (ERR_INVALID_ADDRESS_SYNTAX). Absente, ou pas un texte : ERR_INVALID_PARAMETER.
            'adresse' => ['present', 'string'],
            'bibliotheque' => ['nullable', 'string', 'regex:'.Contrat::IDENTIFIANT],
        ];
    }

    /**
     * Le contrat renvoie toutes les erreurs d'un coup. Si un autre champ est refusé, le contrôleur ne tourne
     * pas : on ajoute donc ici les erreurs de l'adresse, pour ne pas les annoncer une requête plus tard.
     */
    protected function failedValidation(Validator $validator): never
    {
        $erreurs = ErreurApi::depuisLaravel(new ValidationException($validator))->erreurs;
        $adresse = $this->input('adresse');

        if (is_string($adresse)) {
            $erreurs = [...app(Validateur::class)->validerPage($adresse)->erreurs, ...$erreurs];
        }

        throw new ErreurApi($erreurs);
    }
}
