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
 */
class RechercheController extends Controller
{
    /** POST /recherches, porte réseau : appelée par les pairs pendant une recherche réseau. Rien n'est enregistré. */
    public function reseau(ChercherTexteRequest $request, RechercheLocale $recherche): RechercheResource
    {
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
        /** @var User|null $membre */
        $membre = $request->user('sanctum');
        $membre?->recherches()->create([
            'texte' => $resultat->texte,
            'mode' => $resultat->mode,
            'portee' => PorteeRecherche::Locale,
        ]);
        ActiviteJour::compter('recherches');

        return new RechercheResource($resultat);
    }
}
