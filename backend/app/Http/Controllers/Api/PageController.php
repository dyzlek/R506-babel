<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Babel\Page;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageResource;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

class PageController extends Controller
{
    /**
     * B1 : lire une page par son adresse (F1). Porte réseau : c'est la route des autres bibliothèques.
     * L'application web utilise LirePageController, qui ajoute ce que nos membres ont laissé sur la page.
     *
     * Le moteur est injecté par le conteneur : on ne fait jamais « new Moteur() » (il a besoin de la clé,
     * que seul le service provider du paquet sait lire dans la configuration).
     */
    public function __invoke(string $adresse, Designation $designation, Moteur $moteur): PageResource
    {
        // F5 décide avant tout appel au moteur : 422, ou 404 si l'adresse est bien écrite mais que la page
        // n'existe pas. Une adresse de livre est refusée sur le champ « page ».
        $designation->exigerUnePage($adresse);

        $page = new Page(Bibliotheque::locale()->identifiant, $adresse, $moteur->lire($adresse));

        // A11 · règle 21 : un compteur par jour, jamais une ligne par lecture (ni qui, ni quoi).
        ActiviteJour::compter('pages_lues');

        return new PageResource($page);
    }
}
