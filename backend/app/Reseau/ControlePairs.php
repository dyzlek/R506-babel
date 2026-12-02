<?php

namespace App\Reseau;

use App\Models\Bibliotheque;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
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
 */
final class ControlePairs
{
    public function __construct(private readonly SchemasDuContrat $schemas) {}

    /** @return array{en_ligne: int, en_echec: int} */
    public function controler(): array
    {
        $pairs = Bibliotheque::query()->connues()->where('est_locale', false)->get()->keyBy('identifiant');
        if ($pairs->isEmpty()) {
            return ['en_ligne' => 0, 'en_echec' => 0];
        }

        $reponses = Http::pool(fn (Pool $pool) => $pairs
            ->map(fn (Bibliotheque $pair, string $identifiant) => ClientPair::requete($pool->as($identifiant), $pair)->get('/identite'))
            ->all());

        $bilan = ['en_ligne' => 0, 'en_echec' => 0];
        foreach ($pairs as $identifiant => $pair) {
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
            $pair->fill(Arr::only((array) $reponse->json(), ['nom', 'description', 'empreinte_cle', 'application_web']));
            ClientPair::noterSucces($pair); // enregistre aussi les champs ci-dessus
            $bilan['en_ligne']++;
        }

        return $bilan;
    }
}
