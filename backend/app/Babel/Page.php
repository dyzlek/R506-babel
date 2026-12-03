<?php

namespace App\Babel;

/**
 * Une page lue : sa bibliothèque, son adresse et son texte. Rien n'est stocké en base (aucune table ne garde
 * de texte de page) : cet objet n'existe que le temps de la réponse. Il sert de « ressource » à PageResource,
 * à la place d'un modèle.
 *
 * Pourquoi pas de table ? Le moteur recalcule le texte à partir de l'adresse en 1 à 2 ms : ranger 3 200
 * caractères par page ne servirait à rien, et le cahier des charges l'interdit.
 */
final readonly class Page
{
    public function __construct(
        public string $bibliotheque, // où la page a été lue
        public string $adresse,      // son adresse
        public string $texte,        // ses 3 200 caractères, calculés par le moteur (Moteur::lire)
    ) {}
}
