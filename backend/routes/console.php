<?php

use App\Jobs\ConvertirAdressesImportees;
use App\Jobs\ReverifierPublications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Étape 2 de la modération (#35) : relire chaque nuit les pages désignées par ce qui est publié, pour
// rattraper un texte banni appliqué pendant que la file était arrêtée, et plus tard les pages des pairs.
// En production : une tâche cron « php artisan schedule:run » chaque minute (doc Laravel, Task Scheduling).
Schedule::job(new ReverifierPublications)->daily();

// Liens courts de visiteurs expirés depuis 30 jours : effacés chaque nuit (règle 11).
Schedule::command('liens-courts:nettoyer')->daily();

// Le réseau (#34). L'annonce donne les pairs, le contrôle dit lesquels répondent (A9). En développement :
// « php artisan schedule:work » ; « php artisan reseau:annoncer » pour s'annoncer tout de suite au démarrage.
Schedule::command('reseau:annoncer')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('reseau:controler')->everyFiveMinutes()->withoutOverlapping();

// A7 · B5 : les textes bannis des pairs, proposés à l'administrateur. Un bannissement change rarement : 15 minutes.
Schedule::command('reseau:relever-textes-bannis')->everyFifteenMinutes()->withoutOverlapping();

// M12 : les adresses importées qui désignent encore une autre bibliothèque, réessayées tant qu'il en reste.
Schedule::job(new ConvertirAdressesImportees)->everyTenMinutes();
