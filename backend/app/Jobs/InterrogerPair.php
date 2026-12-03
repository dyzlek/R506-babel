<?php

namespace App\Jobs;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Reseau\ClientPair;
use App\Reseau\RechercheReseau;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * V15 : une tâche par pair (livrable 4). Elle appelle POST /recherches chez lui (2 secondes au plus, ClientPair),
 * puis range le résultat dans la recherche, qui le publie aussitôt (« resultat ») : l'application web voit
 * arriver les pairs un par un, le plus rapide d'abord.
 *
 * En file d'attente (QUEUE_CONNECTION=database, « php artisan queue:work ») : la requête HTTP de l'application web
 * n'attend pas les pairs. Les tâches d'une même recherche sont indépendantes : avec plusieurs « queue:work »,
 * elles partent en parallèle ; avec un seul, l'une après l'autre (2 secondes au plus chacune).
 *
 * Une seule tentative : rejouer une recherche 2 minutes plus tard n'aurait plus de sens pour la personne qui
 * attend. Toute panne donne « sans_reponse », pour que la recherche se termine quand même.
 */
class InterrogerPair implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // nombre d'essais : un seul

    public int $timeout = 15; // secondes : au-delà, le worker arrête la tâche

    /** Seulement des valeurs simples : la tâche est sérialisée pour aller en file (jamais le moteur ni un client HTTP). */
    public function __construct(
        public string $recherche,
        public int $pairId,
        public string $texte,
        public string $mode,
    ) {}

    public function handle(ClientPair $client, RechercheReseau $recherches): void
    {
        // findOrFail : la ligne de cet id, ou une exception si elle n'existe plus (alors failed() est appelée).
        $pair = Bibliotheque::query()->findOrFail($this->pairId);

        try {
            $reponse = $client->envoyer($pair, '/recherches', 'ResultatRecherche', ['texte' => $this->texte, 'mode' => $this->mode]);
        } catch (ErreurApi $erreur) {
            // 429 chez lui : occupé, ce n'est pas un échec. Le reste (éteint, trop lent, hors contrat) : sans réponse.
            $this->ranger($recherches, $pair, $erreur->code() === 'ERR_PEER_BUSY' ? 'occupe' : 'sans_reponse');

            return;
        }

        $this->ranger($recherches, $pair, 'trouve', $reponse['adresse'], $reponse['texte_normalise']);
    }

    /** Une panne imprévue (base, cache…) : le pair compte comme sans réponse, et la recherche peut se terminer. */
    public function failed(?Throwable $exception): void
    {
        $pair = Bibliotheque::query()->find($this->pairId);
        if ($pair !== null) {
            $this->ranger(app(RechercheReseau::class), $pair, 'sans_reponse');
        }
    }

    /** Le résultat d'un pair, au format ResultatPair du contrat. */
    private function ranger(RechercheReseau $recherches, Bibliotheque $pair, string $statut, mixed $adresse = null, mixed $texteNormalise = null): void
    {
        $recherches->ajouter($this->recherche, [
            'bibliotheque' => $pair->identifiant,
            'statut' => $statut,
            'adresse' => $adresse,
            'texte_normalise' => $texteNormalise,
            'recu_le' => now()->toIso8601String(),
        ]);
    }
}
