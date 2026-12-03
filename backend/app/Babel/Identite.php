<?php

namespace App\Babel;

/**
 * Ce qu'une bibliothèque dit d'elle-même au réseau (B6). Jamais la clé : seulement son empreinte.
 *
 * Une « boîte » de valeurs figée (final readonly), remplie par IdentiteLocale puis transformée en JSON par
 * IdentiteResource pour la route GET /api/v1/identite.
 */
final readonly class Identite
{
    public function __construct(
        public string $identifiant,       // le nom court et unique sur le réseau, par exemple « dylan-babel »
        public string $nom,               // le nom affiché, choisi par l'administrateur
        public string $description,       // un texte de présentation (chaîne vide s'il n'y en a pas)
        public string $empreinte,         // l'empreinte de la clé du moteur (64 caractères), jamais la clé elle-même
        public ?string $applicationWeb,   // l'adresse de notre front Angular ; le « ? » veut dire « ou null » (pas encore en ligne)
    ) {}
}
