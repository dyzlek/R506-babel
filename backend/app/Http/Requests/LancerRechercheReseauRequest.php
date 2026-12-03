<?php

namespace App\Http\Requests;

use App\Babel\Contrat;
use App\Exceptions\ErreurApi;

/**
 * V15 : { "identifiant": UUID v4, "texte": "…", "mode": "…" }. Le texte et le mode se contrôlent comme pour une
 * recherche locale (ChercherTexteRequest) ; l'identifiant est tiré par l'application web, qui s'abonne au canal
 * AVANT de lancer la recherche, pour ne pas manquer le résultat d'un pair très rapide.
 *
 * « extends ChercherTexteRequest » : elle hérite de toutes ses règles, et ajoute seulement l'identifiant.
 */
class LancerRechercheReseauRequest extends ChercherTexteRequest
{
    /** Avant la validation : l'identifiant doit être un UUID v4 (format défini dans Contrat::UUID_V4). */
    protected function prepareForValidation(): void
    {
        $identifiant = $this->input('identifiant');
        if (! is_string($identifiant) || preg_match(Contrat::UUID_V4, $identifiant) !== 1) {
            throw ErreurApi::parametre('identifiant', 'L\'identifiant doit être un UUID v4 en minuscules.');
        }

        // Puis les contrôles de la classe mère (texte et mode).
        parent::prepareForValidation();
    }

    /** L'identifiant, prêt à l'emploi pour le contrôleur. */
    public function identifiant(): string
    {
        return (string) $this->input('identifiant');
    }
}
