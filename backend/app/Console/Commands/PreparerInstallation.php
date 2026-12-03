<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Prépare un clone neuf, sans jamais rien écraser : lancée par « composer install » à la racine du dépôt
 * (composer.json de la racine), pour que les trois commandes du correcteur suffisent.
 *
 * - .env copié depuis .env.example s'il n'existe pas ;
 * - APP_KEY tirée si elle est vide (jamais remplacée : elle chiffre les sessions et les secrets en base) ;
 * - BABEL_KEY tirée si elle manque (babel:cle sans --force refuse de remplacer une clé : remplacée, toutes les
 *   adresses déjà partagées changeraient de texte) ;
 * - base SQLite créée si elle manque.
 */
#[Signature('babel:preparer')]
#[Description('Prépare un clone neuf (.env, APP_KEY, BABEL_KEY, base SQLite) sans rien écraser')]
class PreparerInstallation extends Command
{
    public function handle(): int
    {
        // base_path : le chemin complet d'un fichier à la racine du projet Laravel (backend/).
        $env = base_path('.env');
        if (! file_exists($env)) {
            copy(base_path('.env.example'), $env);
            $this->info('.env créé depuis .env.example.');
        }

        $contenu = (string) file_get_contents($env);

        // Le motif cherche une ligne « APP_KEY=quelque chose » (\S+ : au moins un caractère non blanc ; /m : ^ = début de ligne).
        if (preg_match('/^APP_KEY=\S+/m', $contenu) !== 1) {
            // call : lance une autre commande Artisan depuis celle-ci.
            $this->call('key:generate', ['--force' => true]);
        }

        if (preg_match('/^BABEL_KEY=\S+/m', $contenu) !== 1) {
            $this->call('babel:cle');
        }

        $base = database_path('database.sqlite');
        if (config('database.default') === 'sqlite' && ! file_exists($base)) {
            touch($base);
            $this->info('Base SQLite créée.');
        }

        $this->info('Prêt : php artisan migrate:fresh --seed, puis php artisan test.');

        return self::SUCCESS;
    }
}
