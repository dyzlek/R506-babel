<?php

namespace App\Enums;

/** BIBLIOTHEQUE.etat (A9) : hors ligne au 3e échec de suite. */
// enum : une liste fermée de valeurs possibles. « : string » : chaque cas a un texte, celui rangé en base
// (EtatBibliotheque::EnLigne->value vaut 'en_ligne'). Impossible d'écrire un état qui n'existe pas.
enum EtatBibliotheque: string
{
    case EnLigne = 'en_ligne';
    case HorsLigne = 'hors_ligne';
    case Inconnu = 'inconnu';
}
