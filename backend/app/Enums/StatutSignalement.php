<?php

namespace App\Enums;

/** SIGNALEMENT.statut (A4). */
// enum : voir EtatBibliotheque.
enum StatutSignalement: string
{
    case EnAttente = 'en_attente';
    case Traite = 'traite';
    case Rejete = 'rejete';
}
