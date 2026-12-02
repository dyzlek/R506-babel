<?php

namespace App\Babel;

/**
 * Résultat d'une recherche locale : la bibliothèque où on a cherché, le texte réellement cherché (normalisé,
 * V6), le mode et l'adresse trouvée. Pas de position : l'application web la calcule avec localiser (F4).
 *
 * Pas nommé « Recherche » : c'est le modèle Eloquent de la table RECHERCHE (historique des membres).
 */
final readonly class ResultatRecherche
{
    public function __construct(
        public string $bibliotheque,
        public string $texte,
        public string $mode,
        public string $adresse,
    ) {}
}
