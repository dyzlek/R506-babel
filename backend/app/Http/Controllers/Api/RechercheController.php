<?php

namespace App\Http\Controllers\Api;

use App\Babel\RechercheLocale;
use App\Enums\PorteeRecherche;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChercherTexteRequest;
use App\Http\Resources\RechercheResource;
use App\Models\ActiviteJour;
use App\Models\User;

/**
 * Chercher un texte dans cette bibliothèque (V4, V5, V6, B2). Les deux portes cherchent de la même façon
 * (App\Babel\RechercheLocale) : seul change ce qu'elles gardent.
 *
 * Deux actions, deux routes : reseau() pour POST /api/v1/recherches et application() pour POST /api/v1/app/recherches.
 */
class RechercheController extends Controller
{
    /** POST /recherches, porte réseau : appelée par les pairs pendant une recherche réseau. Rien n'est enregistré. */
    public function reseau(ChercherTexteRequest $request, RechercheLocale $recherche): RechercheResource
    {
        // ChercherTexteRequest a déjà validé le texte et le mode ; texte() et mode() les renvoient.
        return new RechercheResource($recherche->chercher($request->texte(), $request->mode()));
    }

    /**
     * POST /app/recherches, porte application. Règle 12 : pour un membre, la recherche va dans son historique
     * (M8), sans l'adresse (la même recherche la redonne). Un visiteur ne laisse qu'un compteur.
     */
    public function application(ChercherTexteRequest $request, RechercheLocale $recherche): RechercheResource
    {
        $resultat = $recherche->chercher($request->texte(), $request->mode());

        // La route est publique : user('sanctum') regarde s'il y a quand même un membre.
        // (Il renvoie le membre si un jeton valide est envoyé, sinon null, sans jamais refuser la requête.)
        /** @var User|null $membre */
        $membre = $request->user('sanctum');
        // « ?-> » : on n'enregistre dans l'historique que s'il y a un membre.
        $membre?->recherches()->create([
            'texte' => $resultat->texte,
            'mode' => $resultat->mode,
            'portee' => PorteeRecherche::Locale,
        ]);
        ActiviteJour::compter('recherches'); // le compteur du jour, pour les statistiques

        return new RechercheResource($resultat);
    }
}
