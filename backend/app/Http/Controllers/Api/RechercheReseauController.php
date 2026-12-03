<?php

namespace App\Http\Controllers\Api;

use App\Babel\Contrat;
use App\Enums\PorteeRecherche;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\LancerRechercheReseauRequest;
use App\Models\ActiviteJour;
use App\Models\User;
use App\Reseau\RechercheReseau;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/**
 * V15 : chercher sur tout le réseau. Le travail est dans App\Reseau\RechercheReseau ; ici, seulement HTTP.
 *
 * store() : POST /app/recherches-reseau (lancer) ; show() : GET /app/recherches-reseau/{identifiant} (relire).
 */
class RechercheReseauController extends Controller
{
    /**
     * 202 Accepted : la recherche est lancée, pas finie. On renvoie tout de suite le résultat d'ici et la liste
     * des pairs interrogés ; leurs résultats arrivent ensuite par le canal temps réel (ou par show()).
     */
    public function store(LancerRechercheReseauRequest $request, RechercheReseau $recherches): JsonResponse
    {
        $etat = $recherches->lancer($request->identifiant(), $request->texte(), $request->mode());

        // Règle 12 : dans l'historique d'un membre, avec la portée « reseau » (sans l'adresse).
        /** @var User|null $membre */
        $membre = $request->user('sanctum');
        $membre?->recherches()->create(['texte' => $etat->texteNormalise, 'mode' => $etat->mode, 'portee' => PorteeRecherche::Reseau]);
        ActiviteJour::compter('recherches');

        // Le schéma RechercheReseauLancee : l'état de départ, sans « etat » ni « resultats », plus le délai et le canal.
        // Arr::only garde seulement les clés listées ; « ... » les recopie dans le nouveau tableau.
        // Le 2e argument de json() est le statut HTTP : 202.
        return response()->json([
            ...Arr::only($etat->versTableau(), ['identifiant', 'texte_normalise', 'mode', 'locale', 'interroges', 'absents']),
            'delai_pair_ms' => Contrat::DELAI_PAIR_MS,
            'canal' => 'recherche-reseau.'.$etat->identifiant, // le canal WebSocket où écouter les résultats
        ], 202);
    }

    /** L'état et les résultats déjà arrivés : pour rattraper un événement manqué, ou sans temps réel. */
    public function show(string $identifiant, RechercheReseau $recherches): JsonResponse
    {
        // Inconnue ou expirée : 404.
        $etat = $recherches->etat($identifiant) ?? throw ErreurApi::introuvable('identifiant');

        return response()->json($etat->versTableau());
    }
}
