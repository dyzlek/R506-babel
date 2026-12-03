<?php

namespace App\Babel;

/**
 * Résultat d'une recherche locale : la bibliothèque où on a cherché, le texte réellement cherché (normalisé,
 * V6), le mode et l'adresse trouvée. Pas de position : l'application web la calcule avec localiser (F4).
 *
 * Pas nommé « Recherche » : c'est le modèle Eloquent de la table RECHERCHE (historique des membres).
 *
 * Fabriqué par RechercheLocale::chercher(), puis transformé en JSON par une Resource.
 */
final readonly class ResultatRecherche
{
    public function __construct(
        public string $bibliotheque, // l'identifiant de notre bibliothèque
        public string $texte,        // le texte APRÈS normalisation (F3) : c'est lui qu'on a vraiment cherché
        public string $mode,         // « exact », « bruit » ou « page » (les trois modes du moteur)
        public string $adresse,      // l'adresse de la page qui contient ce texte
    ) {}
}
