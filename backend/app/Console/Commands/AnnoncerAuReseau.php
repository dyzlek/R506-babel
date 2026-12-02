<?php

namespace App\Console\Commands;

use App\Reseau\Annuaire;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * S'annoncer à l'annuaire (au démarrage, puis toutes les 5 minutes : routes/console.php). En retour, il donne
 * les autres bibliothèques, rangées dans BIBLIOTHEQUE. APP_URL doit être l'URL publique (ngrok) : l'annuaire
 * appelle notre GET /api/v1/identite pour vérifier que c'est bien nous.
 */
#[Signature('reseau:annoncer')]
#[Description('Annonce la bibliothèque à l\'annuaire et met à jour la liste des pairs')]
class AnnoncerAuReseau extends Command
{
    public function handle(Annuaire $annuaire): int
    {
        try {
            $bilan = $annuaire->annoncer();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Annonce acceptée : {$bilan['pairs']} pair(s) dans l'annuaire.");
        foreach ($bilan['avertissements'] as $avertissement) {
            $this->warn('Avertissement de l\'annuaire : '.$avertissement);
        }

        return self::SUCCESS;
    }
}
