<?php

namespace App\Http\Controllers\Api;

use App\Babel\Validateur;
use App\Http\Controllers\Controller;
use App\Http\Requests\LirePagesRequest;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

/** POST /api/v1/lectures : lire plusieurs pages en un seul appel (porte réseau). */
class LecturesController extends Controller
{
    /**
     * B1 : lire jusqu'à 50 pages en un appel. Les pairs s'en servent pour vérifier nos pages contre LEURS textes
     * bannis (V21), pour les 410 pages d'un livre, ou pour convertir un compte importé (M12) : sans elle, ils
     * épuiseraient leur quota page par page. L'appel compte pour une seule requête dans la limite de débit.
     *
     * Toujours 200 : une adresse refusée reçoit ses erreurs (F5) à sa place, dans l'ordre de la demande.
     *
     * LirePagesRequest a déjà vérifié la forme du corps (une liste de 1 à 50 textes) avant d'arriver ici.
     */
    public function __invoke(LirePagesRequest $request, Validateur $validateur, Moteur $moteur): JsonResponse
    {
        $elements = [];
        foreach ($request->adresses() as $adresse) {
            $resultat = $validateur->validerPage($adresse);
            // Pour chaque adresse : son texte si elle est valide, sinon ses erreurs.
            $elements[] = [
                'adresse' => $adresse,
                'texte' => $resultat->valide ? $moteur->lire($adresse) : null,
                'erreurs' => $resultat->valide ? null : $resultat->erreurs,
            ];
        }

        // Une seule lecture comptée pour l'appel entier (A11).
        ActiviteJour::compter('pages_lues');

        return response()->json(['bibliotheque' => Bibliotheque::locale()->identifiant, 'elements' => $elements]);
    }
}
