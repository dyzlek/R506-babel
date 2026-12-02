<?php

namespace App\Http\Controllers\Api;

use App\Babel\ContextePage;
use App\Babel\Designation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageLueResource;
use App\Models\ActiviteJour;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Http\Request;

class LirePageController extends Controller
{
    /**
     * V1 et V14 : une page et tout ce que l'application web affiche autour, en un seul appel (annotations
     * visibles, score, mon vote, mon marque-page). Ouverte à tous : user('sanctum'), et pas le middleware
     * auth:sanctum, reconnaît un membre s'il y en a un sans refuser les visiteurs.
     */
    public function __invoke(Request $request, string $adresse, Designation $designation, Moteur $moteur): PageLueResource
    {
        // Dans cet ordre : l'adresse est contrôlée avant tout appel réseau, les bornes sont les mêmes partout.
        $designation->exigerUnePage($adresse);
        $bibliotheque = $designation->bibliotheque($request->query('bibliotheque'));

        if (! $bibliotheque->est_locale) {
            // À FAIRE avec le client réseau (#34) : lire la page chez le pair, en 2 secondes au plus. D'ici là,
            // on répond comme pour un pair qui ne répond pas : jamais le texte d'une autre bibliothèque que
            // celle demandée, ce serait une fausse page.
            throw ErreurApi::une('ERR_PEER_UNREACHABLE', 'bibliotheque', 'Cette bibliothèque ne répond pas.');
        }

        $texte = $moteur->lire($adresse);
        ActiviteJour::compter('pages_lues');

        /** @var User|null $lecteur */
        $lecteur = $request->user('sanctum');

        return new PageLueResource(new ContextePage($bibliotheque, $adresse, $lecteur), $texte);
    }
}
