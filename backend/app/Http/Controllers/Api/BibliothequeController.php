<?php

namespace App\Http\Controllers\Api;

use App\Babel\Contrat;
use App\Babel\Moderation;
use App\Babel\PageDesignee;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListeRequest;
use App\Http\Resources\BibliothequeReseauResource;
use App\Models\Bibliotheque;
use App\Reseau\ClientPair;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le réseau vu par l'application web (V13, V15, V16, V21, M13, A9 en vue publique).
 *
 * Pour une autre bibliothèque, c'est NOTRE serveur qui l'appelle (ClientPair), jamais le navigateur : la réponse
 * est vérifiée contre le contrat, filtrée par nos textes bannis, et rien n'est enregistré. Pour la nôtre (notre
 * propre identifiant), on répond comme la porte réseau, sans appel.
 */
class BibliothequeController extends Controller
{
    /** Les bibliothèques connues, la nôtre en premier. Aucun appel réseau : l'état vient du contrôle régulier. */
    public function index(): JsonResponse
    {
        $bibliotheques = Bibliotheque::query()
            ->connues()
            ->orderByDesc('est_locale')
            ->orderBy('identifiant')
            ->get();

        return response()->json(['elements' => BibliothequeReseauResource::collection($bibliotheques)]);
    }

    /** V13 (la nôtre) ou V21 (un pair) : ses collections publiques, telles qu'il les donne. */
    public function collections(ListeRequest $request, string $identifiant, ClientPair $client): JsonResource|JsonResponse
    {
        $bibliotheque = $this->bibliotheque($identifiant);
        if ($bibliotheque->est_locale) {
            return app(CollectionPubliqueController::class)->index($request);
        }

        return response()->json($client->lire($bibliotheque, '/collections', 'ListeCollections', [
            'lot' => $request->lot(),
            'taille' => $request->taille(),
        ]));
    }

    /**
     * Une collection publique et ses pages. Chez un pair : ses pages sont lues là où elles sont (POST /lectures)
     * et celles qui contiennent un de NOS textes bannis appliqués sont retirées avant de répondre (livrable 3).
     */
    public function collection(string $identifiant, string $id, ClientPair $client, Moderation $moderation): JsonResource|JsonResponse
    {
        $bibliotheque = $this->bibliotheque($identifiant);
        if ($bibliotheque->est_locale) {
            return app(CollectionPubliqueController::class)->show($id);
        }

        // L'id part dans l'URL du pair : on n'y laisse passer que la forme du contrat (pas de « ../ » ni de « ? »).
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id) !== 1) {
            throw ErreurApi::introuvable('id');
        }

        $collection = $client->lire($bibliotheque, '/collections/'.$id, 'Collection');
        $collection['pages'] = $this->montrables((array) $collection['pages'], $moderation);
        $collection['nombre_pages'] = count($collection['pages']); // « le nombre de pages montrées »

        return response()->json($collection);
    }

    /** V13 ou V21 : les pages populaires d'une bibliothèque, filtrées de la même façon. */
    public function pagesPopulaires(ListeRequest $request, string $identifiant, ClientPair $client, Moderation $moderation): JsonResponse
    {
        $bibliotheque = $this->bibliotheque($identifiant);
        if ($bibliotheque->est_locale) {
            return app(PagesPopulairesController::class)($request);
        }

        $liste = $client->lire($bibliotheque, '/pages-populaires', 'ListePagesPopulaires', ['taille' => $request->taille()]);

        return response()->json(['elements' => $this->montrables((array) $liste['elements'], $moderation)]);
    }

    /** Inconnue ou mal écrite : 404, comme une ressource inconnue. On ne propose que les bibliothèques de l'annuaire. */
    private function bibliotheque(string $identifiant): Bibliotheque
    {
        $bibliotheque = preg_match(Contrat::IDENTIFIANT, $identifiant) === 1
            ? Bibliotheque::query()->connues()->where('identifiant', $identifiant)->first()
            : null;

        return $bibliotheque ?? throw ErreurApi::une('ERR_UNKNOWN_LIBRARY', 'identifiant', 'Cette bibliothèque ne fait pas partie du réseau.');
    }

    /**
     * Garde, dans l'ordre, les pages qu'on peut montrer ({bibliotheque, adresse, …} vérifiées par le contrat).
     *
     * @param  array<int, mixed>  $pages
     * @return list<mixed>
     */
    private function montrables(array $pages, Moderation $moderation): array
    {
        $designees = array_map(fn (array $page) => new PageDesignee($page['bibliotheque'], $page['adresse']), $pages);
        $montrer = $moderation->montrables($designees);

        return array_values(array_filter($pages, fn (int $i) => $montrer[$i], ARRAY_FILTER_USE_KEY));
    }
}
