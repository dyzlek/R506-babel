<?php

use App\Jobs\ConvertirAdressesImportees;
use App\Jobs\ReverifierPublications;
use Illuminate\Support\Facades\Schedule;

/*
| Les tâches planifiées. En développement : « php artisan schedule:work ».
| En production : une tâche cron qui lance « php artisan schedule:run » chaque minute.
*/

// Schedule::command lance une commande Artisan, Schedule::job range une tâche dans la file. everyFiveMinutes,
// daily… : la fréquence. withoutOverlapping : ne relance pas si la précédente tourne encore.

// Le réseau. L'annonce donne la liste des pairs, le contrôle dit lesquels répondent (A9).
Schedule::command('reseau:annoncer')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('reseau:controler')->everyFiveMinutes()->withoutOverlapping();
// A7, B5 : les textes bannis des pairs, proposés à l'administrateur. Un bannissement change rarement.
Schedule::command('reseau:relever-textes-bannis')->everyFifteenMinutes()->withoutOverlapping();
// M12 : les adresses importées qui désignent encore une autre bibliothèque, réessayées tant qu'il en reste.
Schedule::job(new ConvertirAdressesImportees)->everyTenMinutes();

// Chaque nuit. Modération (#35) : relire les pages désignées par ce qui est publié, pour rattraper un texte banni
// appliqué pendant que la file était arrêtée. Puis effacer les liens courts de visiteurs expirés (règle 11).
Schedule::job(new ReverifierPublications)->daily();
Schedule::command('liens-courts:nettoyer')->daily();
// Les jetons Sanctum expirés (30 jours, config/sanctum.php) : refusés dès l'expiration, effacés ici.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
