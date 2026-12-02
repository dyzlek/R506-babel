<?php

namespace App\Reseau;

use App\Babel\Contrat;
use App\Babel\RechercheLocale;
use App\Enums\EtatBibliotheque;
use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Exceptions\ErreurApi;
use App\Jobs\InterrogerPair;
use App\Models\Bibliotheque;
use Illuminate\Support\Facades\Cache;

/**
 * V15 : chercher sur tout le réseau, selon le déroulé du livrable 4.
 *
 *  1. chercher chez nous (RechercheLocale, qui normalise : F3 une seule fois, le texte normalisé part aux pairs) ;
 *  2. une tâche par pair en ligne (InterrogerPair), en file d'attente : on répond 202 tout de suite, sans attendre ;
 *  3. chaque tâche range son résultat ici et publie l'événement « resultat » sur le canal de la recherche ;
 *  4. la dernière publie « terminee ».
 *
 * L'état vit dans le CACHE, pas en base : il ne sert que quelques minutes (« au moins 10 minutes » au contrat),
 * et le cache l'efface tout seul. Plusieurs tâches peuvent finir en même temps : chaque écriture se fait sous
 * un verrou (Cache::lock), sinon deux résultats arrivés ensemble pourraient s'écraser (lire, ajouter, écrire).
 */
final class RechercheReseau
{
    public function __construct(private readonly RechercheLocale $recherche) {}

    /**
     * @throws ErreurApi 409 si cet identifiant a déjà servi, 422 si le texte est refusé
     */
    public function lancer(string $identifiant, string $texte, string $mode): EtatRechercheReseau
    {
        if (Cache::has($this->cle($identifiant))) {
            throw $this->dejaPris();
        }

        $locale = $this->recherche->chercher($texte, $mode);

        $pairs = Bibliotheque::query()->connues()->where('est_locale', false)->orderBy('identifiant')->get();
        [$interroges, $absents] = $pairs->partition(fn (Bibliotheque $pair) => $this->interrogeable($pair));

        $etat = new EtatRechercheReseau(
            identifiant: $identifiant,
            texteNormalise: $locale->texte,
            mode: $mode,
            bibliothequeLocale: $locale->bibliotheque,
            adresseLocale: $locale->adresse,
            interroges: array_values($interroges->map(fn (Bibliotheque $pair) => $pair->identifiant)->all()),
            absents: array_values($absents->map(fn (Bibliotheque $pair) => $pair->identifiant)->all()),
            lanceeLe: now()->toIso8601String(),
        );

        // add() et pas put() : si deux demandes avec le même identifiant arrivent en même temps, une seule gagne.
        if (! Cache::add($this->cle($identifiant), $etat, now()->addMinutes(Contrat::RECHERCHE_RESEAU_MINUTES))) {
            throw $this->dejaPris();
        }

        if ($etat->estTerminee()) {
            $this->publier(new RechercheReseauTerminee($identifiant, 0, 0, $etat->absents)); // personne à interroger
        }
        foreach ($interroges as $pair) {
            InterrogerPair::dispatch($identifiant, $pair->id, $locale->texte, $mode);
        }

        return $etat;
    }

    /** L'état d'une recherche, ou null si elle est inconnue ou expirée. */
    public function etat(string $identifiant): ?EtatRechercheReseau
    {
        $etat = Cache::get($this->cle($identifiant));

        return $etat instanceof EtatRechercheReseau ? $etat : null;
    }

    /**
     * Range le résultat d'un pair (schéma ResultatPair) et le publie. Le dernier arrivé termine la recherche.
     *
     * @param  array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}  $resultat
     */
    public function ajouter(string $identifiant, array $resultat): void
    {
        $etat = Cache::lock($this->cle($identifiant).':verrou', 10)->block(5, function () use ($identifiant, $resultat): ?EtatRechercheReseau {
            $etat = $this->etat($identifiant);
            // Expirée, ou déjà un résultat pour ce pair (tâche rejouée) : on n'ajoute rien.
            if ($etat === null || $etat->aDejaRepondu($resultat['bibliotheque'])) {
                return null;
            }

            $etat->resultats[] = $resultat;
            Cache::put($this->cle($identifiant), $etat, now()->addMinutes(Contrat::RECHERCHE_RESEAU_MINUTES));

            return $etat;
        });

        if (! $etat instanceof EtatRechercheReseau) {
            return;
        }

        $this->publier(new ResultatRechercheReseau($identifiant, $resultat));
        if ($etat->estTerminee()) {
            $this->publier(new RechercheReseauTerminee($identifiant, count($etat->interroges), count($etat->ontRepondu()), $etat->sansReponse()));
        }
    }

    /**
     * Publie un événement sur le WebSocket (Reverb). Le temps réel est un plus : l'état est déjà rangé dans le
     * cache, et l'application web peut toujours interroger GET /app/recherches-reseau/{identifiant}. Si le serveur
     * Reverb est arrêté, on note l'erreur dans le journal (report) au lieu de faire échouer la recherche.
     */
    private function publier(ResultatRechercheReseau|RechercheReseauTerminee $evenement): void
    {
        rescue(fn () => event($evenement), report: true);
    }

    /**
     * En ligne pour l'annuaire (annoncé depuis moins de 15 minutes) ET pas hors ligne pour nous (moins de
     * 3 échecs de suite). Un pair jamais contrôlé (« inconnu ») est interrogé : c'est le seul moyen de savoir.
     */
    private function interrogeable(Bibliotheque $pair): bool
    {
        return $pair->etat !== EtatBibliotheque::HorsLigne
            && $pair->vue_annuaire_le !== null
            && $pair->vue_annuaire_le->greaterThan(now()->subMinutes(Contrat::ANNONCE_VALABLE_MINUTES));
    }

    private function dejaPris(): ErreurApi
    {
        return ErreurApi::une('ERR_ALREADY_EXISTS', 'identifiant', 'Une recherche porte déjà cet identifiant.');
    }

    private function cle(string $identifiant): string
    {
        return 'recherche-reseau:'.$identifiant;
    }
}
