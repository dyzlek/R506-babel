<?php

namespace App\Filament\Widgets;

use App\Babel\Statistiques;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** A7, A9 : le réseau en un coup d'œil sur le tableau de bord. Le détail est dans /admin/reseau et /admin/textes-bannis. */
// Un widget : un bloc du tableau de bord de /admin. StatsOverviewWidget affiche des cases chiffrées
// (Stat::make(titre, valeur)). $sort : sa place sur la page.
class EtatDuReseau extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Réseau';

    protected function getStats(): array
    {
        $stats = app(Statistiques::class);
        $reseau = $stats->reseau();
        $aExaminer = $stats->textesBannisAExaminer();

        return [
            Stat::make('Pairs en ligne', $reseau['en_ligne'].' / '.$reseau['connus'])
                ->description('selon le dernier contrôle (toutes les 5 min)')
                ->color($reseau['en_ligne'] > 0 ? 'success' : 'gray'),
            Stat::make('Pairs hors ligne', $reseau['hors_ligne'])
                ->description('3 échecs de suite')
                ->color($reseau['hors_ligne'] > 0 ? 'warning' : 'success'),
            Stat::make('Clés changées', $reseau['cles_changees'])
                ->description('leurs adresses enregistrées ne désignent plus les mêmes textes')
                ->color($reseau['cles_changees'] > 0 ? 'danger' : 'success'),
            Stat::make('Textes bannis à examiner', $aExaminer)
                ->description('relevés chez les pairs')
                // route(nom) : l'adresse d'une route à partir de son nom ; la case devient un lien.
                ->url(route('filament.admin.resources.textes-bannis.index'))
                ->color($aExaminer > 0 ? 'warning' : 'success'),
        ];
    }
}
