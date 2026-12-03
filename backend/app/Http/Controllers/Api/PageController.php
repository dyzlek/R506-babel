<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Babel\Page;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageResource;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

/**
 * GET /api/v1/pages/{adresse} : lire une page (porte réseau).
 *
 * Le chemin d'une requête, de bout en bout :
 * routes/api.php → ce contrôleur → Designation (F5) → Moteur::lire (F1) → PageResource → JSON.
 */
class PageController extends Controller
{
    /**
     * B1 : lire une page par son adresse (F1). Porte réseau : c'est la route des autres bibliothèques.
     * L'application web utilise LirePageController, qui ajoute ce que nos membres ont laissé sur la page.
     *
     * Le moteur est injecté par le conteneur : on ne fait jamais « new Moteur() » (il a besoin de la clé,
     * que seul le service provider du paquet sait lire dans la configuration).
     *
     * $adresse vient de l'URL ({adresse} dans la route) ; les deux autres paramètres sont fournis par Laravel.
     */
    public function __invoke(string $adresse, Designation $designation, Moteur $moteur): PageResource
    {
        // F5 décide avant tout appel au moteur : 422, ou 404 si l'adresse est bien écrite mais que la page
        // n'existe pas. Une adresse de livre est refusée sur le champ « page ».
        // (Si l'adresse est refusée, une exception part : la suite de la fonction n'est pas exécutée.)
        $designation->exigerUnePage($adresse);

        // Le moteur calcule les 3 200 caractères de la page.
        $page = new Page(Bibliotheque::locale()->identifiant, $adresse, $moteur->lire($adresse));

        // A11 · règle 21 : un compteur par jour, jamais une ligne par lecture (ni qui, ni quoi).
        ActiviteJour::compter('pages_lues');

        return new PageResource($page);
    }
}
