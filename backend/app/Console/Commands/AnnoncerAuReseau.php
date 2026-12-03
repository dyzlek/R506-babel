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
// Une commande Artisan : se lance par « php artisan reseau:annoncer ». #[Signature] : son nom (et ses
// arguments) ; #[Description] : le texte montré par « php artisan list ».
#[Signature('reseau:annoncer')]
#[Description('Annonce la bibliothèque à l\'annuaire et met à jour la liste des pairs')]
class AnnoncerAuReseau extends Command
{
    // handle() : ce que fait la commande. Laravel fabrique et passe l'Annuaire tout seul (injection).
    // Elle renvoie un code de sortie : SUCCESS (0) ou FAILURE (1), lu par le planificateur et les scripts.
    public function handle(Annuaire $annuaire): int
    {
        // try / catch : si annoncer() lance une RuntimeException, on l'attrape ici au lieu de planter.
        try {
            $bilan = $annuaire->annoncer();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // info / warn / error : écrivent dans le terminal, en vert, jaune ou rouge.
        $this->info("Annonce acceptée : {$bilan['pairs']} pair(s) dans l'annuaire.");
        foreach ($bilan['avertissements'] as $avertissement) {
            $this->warn('Avertissement de l\'annuaire : '.$avertissement);
        }

        return self::SUCCESS;
    }
}
