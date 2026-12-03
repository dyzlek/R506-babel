<?php

namespace App\Console\Commands;

use App\Reseau\ControlePairs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Le contrôle régulier des pairs (A9) : GET /identite chez chacun, en parallèle, toutes les 5 minutes
 * (routes/console.php). Il tient à jour l'état affiché par GET /app/bibliotheques.
 */
#[Signature('reseau:controler')]
#[Description('Vérifie que chaque pair répond, et note les changements de clé')]
class ControlerLesPairs extends Command
{
    // Commande Artisan (voir AnnoncerAuReseau) : le travail est dans App\Reseau\ControlePairs, injecté ici.
    public function handle(ControlePairs $controle): int
    {
        $bilan = $controle->controler();
        $this->info("{$bilan['en_ligne']} pair(s) ont répondu, {$bilan['en_echec']} en échec.");

        return self::SUCCESS;
    }
}
