<?php

namespace App\Reseau;

use App\Models\Bibliotheque;
use Illuminate\Http\Client\Pool;     // un groupe de requêtes HTTP envoyées en même temps
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;          // petites fonctions utiles sur les tableaux (Arr::only…)
use Illuminate\Support\Facades\Http;

/**
 * Le contrôle régulier des pairs (A9, livrable 4 choix 8), toutes les 5 minutes : GET /identite chez chacun.
 *
 * C'est lui qui fait vivre l'état de GET /app/bibliotheques sans qu'une page de l'application web déclenche un
 * appel réseau : en ligne s'il répond dans le contrat, un échec de plus sinon (hors ligne au 3e), et la date du
 * changement de clé si son empreinte change. Il appelle aussi les pairs hors ligne : c'est le seul moyen de les
 * remettre en ligne.
 *
 * Les appels partent en parallèle (Http::pool) : le contrôle dure 2 secondes au plus, quel que soit le nombre de
 * pairs, au lieu de 2 secondes par pair.
 *
 * Pourquoi pas une tâche par pair dans la file d'attente ? Le contrôle serait alors arrêté avec le worker
 * (queue:work) ; ici, il ne dépend que du planificateur.
 */
final class ControlePairs
{
    public function __construct(private readonly SchemasDuContrat $schemas) {}

    /**
     * Appelle tous les pairs et met à jour leur état. Renvoie combien ont répondu et combien ont échoué.
     *
     * @return array{en_ligne: int, en_echec: int}
     */
    public function controler(): array
    {
        // keyBy('identifiant') : la liste devient [identifiant => pair], pratique pour retrouver chaque réponse.
        $pairs = Bibliotheque::query()->pairs()->get()->keyBy('identifiant');
        if ($pairs->isEmpty()) {
            return ['en_ligne' => 0, 'en_echec' => 0];
        }

        // Http::pool : on décrit toutes les requêtes, Laravel les envoie en même temps et attend la dernière.
        // $pool->as($identifiant) donne un nom à chaque requête, pour retrouver sa réponse dans $reponses.
        $reponses = Http::pool(fn (Pool $pool) => $pairs
            ->map(fn (Bibliotheque $pair, string $identifiant) => ClientPair::requete($pool->as($identifiant), $pair)->get('/identite'))
            ->all());

        $bilan = ['en_ligne' => 0, 'en_echec' => 0];
        foreach ($pairs as $identifiant => $pair) {
            // Une réponse, ou une exception (ConnectionException) si le pair n'a pas répondu.
            $reponse = $reponses[$identifiant] ?? null;

            if ($reponse instanceof Response && $reponse->status() === 429) {
                continue; // occupé : il est là, mais ce n'est ni un succès ni un échec
            }

            // Pas de réponse (ConnectionException), hors contrat, ou une autre bibliothèque derrière cette URL : échec.
            $corps = $reponse instanceof Response && $reponse->status() === 200 ? json_decode($reponse->body()) : null;
            if (! $reponse instanceof Response || ! is_object($corps) || ! $this->schemas->respecte($corps, 'Identite')
                || $reponse->json('identifiant') !== $identifiant) {
                ClientPair::noterEchec($pair);
                $bilan['en_echec']++;

                continue;
            }

            if ($pair->empreinte_cle !== null && $pair->empreinte_cle !== $reponse->json('empreinte_cle')) {
                $pair->cle_changee_le = now(); // A9 : ses adresses enregistrées ne désignent plus les mêmes textes
            }
            // Arr::only garde seulement ces quatre clés de la réponse : on ne recopie rien d'autre du pair.
            $pair->fill(Arr::only((array) $reponse->json(), ['nom', 'description', 'empreinte_cle', 'application_web']));
            ClientPair::noterSucces($pair); // enregistre aussi les champs ci-dessus
            $bilan['en_ligne']++;
        }

        return $bilan;
    }
}
