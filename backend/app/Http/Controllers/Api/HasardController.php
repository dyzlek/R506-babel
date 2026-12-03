<?php

namespace App\Http\Controllers\Api;

use App\Babel\Hasard;
use App\Babel\PageDesignee;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageDesigneeResource;
use App\Models\Bibliotheque;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/app/hasard : l'adresse d'une page tirée au hasard. */
class HasardController extends Controller
{
    /**
     * V9 : tirer une page au hasard (F7). Seulement son adresse : l'application web lit ensuite la page comme
     * n'importe quelle autre, et c'est cette lecture qui compte pour A11.
     */
    public function __invoke(Hasard $hasard): JsonResponse
    {
        // Notre identifiant + une adresse tirée par F7 (app/Babel/Hasard.php).
        $page = new PageDesignee(Bibliotheque::locale()->identifiant, $hasard->auHasard());

        // Chaque appel doit tirer une nouvelle page : no-store, posé par le middleware PasDeCache (routes/api.php).
        // ->response() transforme la Resource en réponse HTTP (JsonResponse), à laquelle on pourrait ajouter des en-têtes.
        return (new PageDesigneeResource($page))->response();
    }
}
