<?php

namespace App\Babel;

/** Schéma PageDesignee du contrat : une page et la bibliothèque où la lire. Rien n'est enregistré. */
final readonly class PageDesignee
{
    public function __construct(
        public string $bibliotheque,
        public string $adresse,
    ) {}
}
