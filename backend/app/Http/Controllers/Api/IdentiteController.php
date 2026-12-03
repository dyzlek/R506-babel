<?php

namespace App\Http\Controllers\Api;

use App\Babel\IdentiteLocale;
use App\Http\Controllers\Controller;
use App\Http\Resources\IdentiteResource;

/**
 * GET /api/v1/identite : la carte d'identité de notre bibliothèque (identifiant, nom, empreinte de la clé…).
 *
 * Un contrôleur « invocable » : il n'a qu'une action, la méthode __invoke. La route l'appelle directement
 * (Route::get('identite', IdentiteController::class) dans routes/api.php).
 */
class IdentiteController extends Controller
{
    /**
     * B6 : qui nous sommes. Route publique, sans jeton : la plateforme la lit pour vérifier notre présence.
     *
     * Laravel voit le paramètre « IdentiteLocale $identite » et fabrique l'objet tout seul (injection).
     * On renvoie une Resource : Laravel la transforme en réponse JSON 200.
     */
    public function __invoke(IdentiteLocale $identite): IdentiteResource
    {
        return new IdentiteResource($identite->lire());
    }
}
