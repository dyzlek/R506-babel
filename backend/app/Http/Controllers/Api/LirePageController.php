<?php

namespace App\Http\Controllers\Api;

use App\Babel\ContextePage;
use App\Babel\Designation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageLueResource;
use App\Models\ActiviteJour;
use App\Models\User;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;
use Illuminate\Http\Request;

class LirePageController extends Controller
{
    /**
     * V1 et V14 : une page et tout ce que l'application web affiche autour, en un seul appel (annotations
     * visibles, score, mon vote, mon marque-page). Ouverte à tous : user('sanctum'), et pas le middleware
     * auth:sanctum, reconnaît un membre s'il y en a un sans refuser les visiteurs.
     */
    public function __invoke(Request $request, string $adresse, Designation $designation, Moteur $moteur, ClientPair $client): PageLueResource
    {
        // Dans cet ordre : l'adresse est contrôlée avant tout appel réseau, les bornes sont les mêmes partout.
        $designation->exigerUnePage($adresse);
        $bibliotheque = $designation->bibliotheque($request->query('bibliotheque'));

        if ($bibliotheque->est_locale) {
            $texte = $moteur->lire($adresse);
            ActiviteJour::compter('pages_lues');
        } else {
            // V16, M13 : une page d'ailleurs se lit chez elle, par notre serveur (2 secondes au plus). Jamais le
            // texte d'une autre bibliothèque que celle demandée : ce serait une fausse page.
            $page = $client->lire($bibliotheque, '/pages/'.$adresse, 'Page');
            if ($page['adresse'] !== $adresse || $page['bibliotheque'] !== $bibliotheque->identifiant) {
                throw ErreurApi::une('ERR_PEER_UNREACHABLE', 'bibliotheque', 'La bibliothèque '.$bibliotheque->identifiant.' a répondu hors contrat.');
            }
            $texte = (string) $page['texte'];
        }

        /** @var User|null $lecteur */
        $lecteur = $request->user('sanctum');

        return new PageLueResource(new ContextePage($bibliotheque, $adresse, $lecteur), $texte);
    }
}
