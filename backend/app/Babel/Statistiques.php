<?php

namespace App\Babel;

use App\Enums\EtatBibliotheque;
use App\Enums\StatutSignalement;
use App\Enums\StatutTexteBanni;
use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;   // une requête Eloquent en cours de construction (pas encore exécutée)
use Illuminate\Support\Collection;          // une liste avec des méthodes pratiques (map, filter, sum…)

/**
 * A11 : les chiffres du back-office, calculés à la demande. Règle 21 : pages lues et recherches viennent
 * des compteurs par jour (ACTIVITE_JOUR), jamais d'une ligne par lecture. Le reste se compte dans les tables.
 *
 * Séparé du widget Filament : on teste les chiffres sans écran, et l'écran ne fait qu'afficher.
 */
final class Statistiques
{
    /** « Actif » = connecté dans les 30 derniers jours. Le CDC ne le définit pas : choix du groupe. */
    public const JOURS_ACTIF = 30;

    /** Le nombre total de comptes : SELECT COUNT(*) FROM users. */
    public function comptes(): int
    {
        return User::query()->count();
    }

    /** Les membres connectés depuis moins de 30 jours. now()->subDays(30) = la date d'il y a 30 jours. */
    public function membresActifs(): int
    {
        return User::query()->where('derniere_connexion_le', '>=', now()->subDays(self::JOURS_ACTIF))->count();
    }

    /** Total sur les $jours derniers jours, aujourd'hui compris. */
    public function pagesLues(int $jours = 7): int
    {
        // (int) convertit le résultat en entier (sum peut renvoyer un texte ou null selon la base).
        return (int) $this->periode($jours)->sum('pages_lues');
    }

    /** Le nombre de recherches sur la période, lu dans les compteurs par jour. */
    public function recherches(int $jours = 7): int
    {
        return (int) $this->periode($jours)->sum('recherches');
    }

    /** @return list<float> un nombre par jour, du plus ancien au plus récent (0 pour un jour sans ligne), pour un graphique */
    public function pagesLuesParJour(int $jours = 7): array
    {
        // pluck('pages_lues', 'jour') : un tableau [jour => pages lues], par exemple ['2026-12-03' => 42].
        $parJour = $this->periode($jours)->pluck('pages_lues', 'jour');

        // range(6, 0) = [6, 5, …, 0] : de « il y a 6 jours » à « aujourd'hui ». Un jour sans ligne vaut 0.
        return array_map(
            fn (int $i) => (float) ($parJour[now()->subDays($i)->toDateString()] ?? 0),
            range($jours - 1, 0),
        );
    }

    /** Les signalements qui attendent une décision de l'administrateur. */
    public function signalementsEnAttente(): int
    {
        return Signalement::query()->where('statut', StatutSignalement::EnAttente)->count();
    }

    /**
     * A9 : l'état du réseau tel que le tiennent l'annonce et le contrôle des pairs (toutes les 5 minutes).
     * Seuls les pairs vus dans l'annuaire comptent ; « en ligne » = a répondu au dernier contrôle.
     *
     * @return array{connus: int, en_ligne: int, hors_ligne: int, cles_changees: int}
     */
    public function reseau(): array
    {
        // Une seule requête : on charge les pairs (seulement les deux colonnes utiles), puis on compte en PHP.
        $pairs = Bibliotheque::query()->pairs()->get(['etat', 'cle_changee_le']);

        return [
            'connus' => $pairs->count(),
            'en_ligne' => $pairs->where('etat', EtatBibliotheque::EnLigne)->count(),
            'hors_ligne' => $pairs->where('etat', EtatBibliotheque::HorsLigne)->count(),
            'cles_changees' => $pairs->whereNotNull('cle_changee_le')->count(),
        ];
    }

    /** A7 : les textes bannis relevés chez les pairs, qui attendent la décision de l'administrateur. */
    public function textesBannisAExaminer(): int
    {
        return TexteBanni::query()->where('statut', StatutTexteBanni::Propose)->count();
    }

    /**
     * Pages les plus partagées : les adresses dont les liens courts ont reçu le plus de visites.
     *
     * @return Collection<int, Adresse>
     */
    public function pagesLesPlusPartagees(int $nombre = 5): Collection
    {
        return Adresse::query()
            ->whereHas('liensCourts')                 // seulement les adresses qui ont au moins un lien court
            ->withSum('liensCourts', 'visites')       // ajoute la colonne calculée liens_courts_sum_visites
            ->withCount('liensCourts')                // ajoute la colonne calculée liens_courts_count
            ->orderByDesc('liens_courts_sum_visites') // les plus visitées d'abord
            ->limit($nombre)
            ->get();
    }

    /**
     * La requête de base des compteurs par jour : les lignes depuis « il y a $jours − 1 jours ».
     * Elle n'est pas exécutée ici : chaque méthode publique la termine (sum, pluck…).
     *
     * @return Builder<ActiviteJour>
     */
    private function periode(int $jours): Builder
    {
        return ActiviteJour::query()->where('jour', '>=', now()->subDays($jours - 1)->toDateString());
    }
}
