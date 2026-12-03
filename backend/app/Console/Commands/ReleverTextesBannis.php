<?php

namespace App\Console\Commands;

use App\Reseau\ReleveTextesBannis;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * A7 · B5 : relève les textes bannis des pairs et les range en « proposé » pour l'administrateur.
 * Planifiée toutes les 15 minutes (routes/console.php) : un bannissement change rarement.
 */
#[Signature('reseau:relever-textes-bannis')]
#[Description('Relève les textes bannis des pairs (jeton réseau) et les propose à l\'administrateur')]
class ReleverTextesBannis extends Command
{
    // Commande Artisan (voir AnnoncerAuReseau) : le travail est dans App\Reseau\ReleveTextesBannis.
    public function handle(ReleveTextesBannis $releve): int
    {
        $bilan = $releve->relever();
        $this->info("{$bilan['pairs']} pair(s) interrogé(s) : {$bilan['nouveaux']} nouveau(x) texte(s) proposé(s), "
            ."{$bilan['retires']} proposition(s) retirée(s), {$bilan['en_echec']} en échec.");

        return self::SUCCESS;
    }
}
