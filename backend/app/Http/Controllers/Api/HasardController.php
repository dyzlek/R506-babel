<?php

namespace App\Http\Controllers\Api;

use App\Babel\Hasard;
use App\Babel\PageDesignee;
use App\Http\Controllers\Controller;
use App\Http\Resources\PageDesigneeResource;
use App\Models\Bibliotheque;
use Illuminate\Http\JsonResponse;

class HasardController extends Controller
{
    /**
     * V9 : tirer une page au hasard (F7). Seulement son adresse : l'application web lit ensuite la page comme
     * n'importe quelle autre, et c'est cette lecture qui compte pour A11.
     */
    public function __invoke(Hasard $hasard): JsonResponse
    {
        $page = new PageDesignee(Bibliotheque::locale()->identifiant, $hasard->auHasard());

        // no-store : chaque appel doit tirer une nouvelle page, ni le navigateur ni un proxy ne la gardent.
        return (new PageDesigneeResource($page))->response()->header('Cache-Control', 'no-store');
    }
}
