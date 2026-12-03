<?php

namespace App\Console\Commands;

use App\Models\LienCourt;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Règle 11 : un lien court créé sans compte expire toujours. On l'efface 30 jours après, avec ses
 * signalements (cascade) : d'ici là, il répond « expiré » (410, contrat), et non « inconnu » (404).
 * Lancée chaque nuit (routes/console.php).
 *
 * Un membre peut aussi donner une date d'expiration à ses liens, mais ils restent à lui, avec leur nombre de
 * visites : lui seul les supprime.
 */
#[Signature('liens-courts:nettoyer')]
#[Description('Efface les liens courts de visiteurs expirés')]
class NettoyerLiensCourts extends Command
{
    private const JOURS_GARDES = 30;

    public function handle(): int
    {
        // Un seul DELETE en SQL ; delete() renvoie le nombre de lignes effacées.
        $effaces = LienCourt::query()
            ->whereNull('user_id')
            ->where('expire_le', '<', now()->subDays(self::JOURS_GARDES))
            ->delete();

        $this->info("$effaces lien(s) court(s) expiré(s) effacé(s).");

        return self::SUCCESS;
    }
}
