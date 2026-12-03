<?php

// Le « dossier logique » de cette classe : App\Babel = le dossier app/Babel/ (voir docs/lire-le-code.md).

namespace App\Babel;

/**
 * Schéma PageDesignee du contrat : une page et la bibliothèque où la lire. Rien n'est enregistré.
 *
 * Pour un débutant : c'est une simple « boîte » à deux valeurs, qu'on remplit puis qu'on transforme en JSON
 * (avec PageDesigneeResource). Exemple de réponse : {"bibliotheque": "dylan-babel", "adresse": "0-w1-s1-v1:1"}.
 * - final : personne ne peut en hériter ;
 * - readonly : une fois créée, la boîte ne change plus.
 */
final readonly class PageDesignee
{
    // Le constructeur reçoit les deux valeurs. Écrire « public string » devant chaque paramètre crée en même
    // temps les propriétés $page->bibliotheque et $page->adresse, lisibles de l'extérieur.
    public function __construct(
        public string $bibliotheque, // l'identifiant de la bibliothèque, par exemple « dylan-babel »
        public string $adresse,      // l'adresse de la page dans cette bibliothèque
    ) {}
}
