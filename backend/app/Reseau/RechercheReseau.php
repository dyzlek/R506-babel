<?php

namespace App\Reseau;

use App\Babel\Contrat;
use App\Babel\RechercheLocale;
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
 *
 * Pourquoi une file d'attente ? Avec 9 pairs à 2 secondes chacun, la requête HTTP pourrait attendre 18 secondes.
 * Avec la file, chaque pair est interrogé à part (par « php artisan queue:work ») et le front est prévenu en
 * temps réel, résultat par résultat.
 */
final class RechercheReseau
{
    public function __construct(private readonly RechercheLocale $recherche) {}

    /**
     * Lance la recherche : cherche chez nous, range l'état dans le cache, et confie une tâche à chaque pair.
     *
     * @throws ErreurApi 409 si cet identifiant a déjà servi, 422 si le texte est refusé
     */
    public function lancer(string $identifiant, string $texte, string $mode): EtatRechercheReseau
    {
        // L'identifiant (un UUID) est choisi par le front ; il ne peut servir qu'une fois.
        if (Cache::has($this->cle($identifiant))) {
            throw $this->dejaPris();
        }

        // 1. Chez nous d'abord (lance une ErreurApi 422 si le texte est refusé).
        $locale = $this->recherche->chercher($texte, $mode);

        // On sépare les pairs en deux groupes : ceux qu'on peut interroger et les autres.
        // partition() renvoie deux listes : [celles où la condition est vraie, celles où elle est fausse].
        $pairs = Bibliotheque::query()->pairs()->get();
        [$interroges, $absents] = $pairs->partition(fn (Bibliotheque $pair) => $pair->estInterrogeable());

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
        // (add n'écrit que si la clé n'existe pas encore, et renvoie false sinon.) L'état expire après 15 minutes.
        if (! Cache::add($this->cle($identifiant), $etat, now()->addMinutes(Contrat::RECHERCHE_RESEAU_MINUTES))) {
            throw $this->dejaPris();
        }

        if ($etat->estTerminee()) {
            $this->publier(new RechercheReseauTerminee($identifiant, 0, 0, $etat->absents)); // personne à interroger
        }
        // 2. Une tâche par pair, déposée dans la file d'attente (dispatch). On ne l'attend pas.
        foreach ($interroges as $pair) {
            InterrogerPair::dispatch($identifiant, $pair->id, $locale->texte, $mode);
        }

        // Le contrôleur répond 202 avec cet état (encore sans résultat des pairs).
        return $etat;
    }

    /** L'état d'une recherche, ou null si elle est inconnue ou expirée. */
    public function etat(string $identifiant): ?EtatRechercheReseau
    {
        $etat = Cache::get($this->cle($identifiant));

        // instanceof vérifie que c'est bien un objet de cette classe (et pas null ou autre chose).
        return $etat instanceof EtatRechercheReseau ? $etat : null;
    }

    /**
     * Range le résultat d'un pair (schéma ResultatPair) et le publie. Le dernier arrivé termine la recherche.
     * Appelé par chaque tâche InterrogerPair.
     *
     * @param  array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}  $resultat
     */
    public function ajouter(string $identifiant, array $resultat): void
    {
        // Cache::lock(nom, 10) : un verrou de 10 s au plus ; block(5, fn) attend jusqu'à 5 s de l'obtenir,
        // exécute la fonction, puis libère le verrou. Une seule tâche à la fois modifie donc l'état.
        $etat = Cache::lock($this->cle($identifiant).':verrou', 10)->block(5, function () use ($identifiant, $resultat): ?EtatRechercheReseau {
            $etat = $this->etat($identifiant);
            // Expirée, ou déjà un résultat pour ce pair (tâche rejouée) : on n'ajoute rien.
            if ($etat === null || $etat->aDejaRepondu($resultat['bibliotheque'])) {
                return null;
            }

            // Lire, ajouter, écrire : les trois étapes protégées par le verrou.
            $etat->resultats[] = $resultat;
            Cache::put($this->cle($identifiant), $etat, now()->addMinutes(Contrat::RECHERCHE_RESEAU_MINUTES));

            return $etat;
        });

        if (! $etat instanceof EtatRechercheReseau) {
            return;
        }

        // 3. et 4. Publier le résultat ; si c'était le dernier, publier aussi la fin.
        $this->publier(new ResultatRechercheReseau($identifiant, $resultat));
        if ($etat->estTerminee()) {
            $this->publier(new RechercheReseauTerminee($identifiant, count($etat->interroges), count($etat->ontRepondu()), $etat->sansReponse()));
        }
    }

    /**
     * Publie un événement sur le WebSocket (Reverb). Le temps réel est un plus : l'état est déjà rangé dans le
     * cache, et l'application web peut toujours interroger GET /app/recherches-reseau/{identifiant}. Si le serveur
     * Reverb est arrêté, on note l'erreur dans le journal (report) au lieu de faire échouer la recherche.
     *
     * « A|B » dans le type du paramètre : il accepte l'un ou l'autre des deux événements.
     */
    private function publier(ResultatRechercheReseau|RechercheReseauTerminee $evenement): void
    {
        rescue(fn () => event($evenement), report: true);
    }

    /** L'erreur 409 du contrat quand l'identifiant est déjà pris. */
    private function dejaPris(): ErreurApi
    {
        return ErreurApi::une('ERR_ALREADY_EXISTS', 'identifiant', 'Une recherche porte déjà cet identifiant.');
    }

    /** Le nom sous lequel l'état est rangé dans le cache. */
    private function cle(string $identifiant): string
    {
        return 'recherche-reseau:'.$identifiant;
    }
}
