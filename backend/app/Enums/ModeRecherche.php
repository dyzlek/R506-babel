<?php

namespace App\Enums;

/**
 * RECHERCHE.mode : les trois modes du moteur. Le MLD n'en gardait que deux ; le contrat d'API garde aussi
 * « page » dans l'historique. L'interface ne propose que exact et bruit (V5).
 */
// enum : liste fermée ; ModeRecherche::from('exact') donne le cas, ->value redonne le texte.
enum ModeRecherche: string
{
    case Exact = 'exact';
    case Bruit = 'bruit';
    case Page = 'page';
}
