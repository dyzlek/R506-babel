<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Babel\Validateur;
use Closure;

/** M3 : mes marque-pages, en entier, ou seulement ceux d'une bibliothèque ou d'un livre. */
class MarquePagesRequest extends ListeRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'bibliotheque' => ['sometimes', 'required', 'string', 'regex:'.Contrat::IDENTIFIANT],
            'livre' => ['sometimes', 'required', 'string', function (string $champ, mixed $valeur, Closure $fail): void {
                if (is_string($valeur) && app(Validateur::class)->valider($valeur)->niveau !== 'livre') {
                    $fail('Ce paramètre doit être l\'adresse d\'un livre, sans « :page ».');
                }
            }],
        ];
    }
}
