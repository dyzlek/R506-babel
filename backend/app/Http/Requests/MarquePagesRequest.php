<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Babel\Validateur;
use Closure;

/**
 * M3 : mes marque-pages, en entier, ou seulement ceux d'une bibliothèque ou d'un livre.
 *
 * Hérite de ListeRequest (les paramètres lot et taille) et ajoute deux filtres facultatifs.
 */
class MarquePagesRequest extends ListeRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // parent::rules() : les règles de ListeRequest, recopiées ici.
            ...parent::rules(),
            // sometimes : la règle ne s'applique que si le champ est envoyé.
            // regex: : le texte doit respecter le format d'identifiant du contrat.
            'bibliotheque' => ['sometimes', 'required', 'string', 'regex:'.Contrat::IDENTIFIANT],
            // Une règle écrite sur place (fonction anonyme) : $fail(message) signale l'erreur.
            'livre' => ['sometimes', 'required', 'string', function (string $champ, mixed $valeur, Closure $fail): void {
                if (is_string($valeur) && app(Validateur::class)->valider($valeur)->niveau !== 'livre') {
                    $fail('Ce paramètre doit être l\'adresse d\'un livre, sans « :page ».');
                }
            }],
        ];
    }
}
