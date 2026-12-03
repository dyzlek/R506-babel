<?php

namespace App\Http\Controllers\Api;

use App\Babel\Designation;
use App\Babel\Moderation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\AjouterPageRequest;
use App\Http\Requests\CreerCollectionRequest;
use App\Http\Requests\ListeRequest;
use App\Http\Requests\ModifierCollectionRequest;
use App\Http\Requests\RangerPagesRequest;
use App\Http\Resources\CollectionResource;
use App\Http\Resources\LotResource;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;

/**
 * Mes collections (M4, M5, M13, règle 8) : créer, renommer, rendre publique, supprimer, ranger des pages dans
 * l'ordre voulu. Celle d'un autre membre répond 404, même publique (Policy) : la lecture publique est dans
 * CollectionPubliqueController.
 *
 * Qui a le droit : #[Middleware('auth:sanctum')] exige un membre (sinon 401), #[Authorize] demande à
 * CollectionPolicy si c'est bien la sienne (sinon 404). #[CurrentUser] donne le membre connecté.
 *
 * Textes bannis (#35) : une page qui arrive dans une collection publique, ou une collection qui devient
 * publique, est vérifiée (App\Babel\Moderation).
 *
 * C'est le contrôleur « complet » à montrer à l'oral : les cinq actions classiques (index, store, show, update,
 * destroy) plus trois actions sur les pages d'une collection.
 */
#[Middleware('auth:sanctum')]
class CollectionController extends Controller
{
    /** La plus récemment modifiée d'abord, avec son nombre de pages (une seule requête, grâce à withCount). */
    public function index(ListeRequest $request, #[CurrentUser] User $membre): LotResource
    {
        $collections = $membre->collections()
            ->withCount('pages')
            ->latest('updated_at')
            ->latest('id')
            ->paginate($request->taille(), page: $request->lot());

        return new LotResource($collections, CollectionResource::class);
    }

    /** M4 : créer une collection, vide et privée par défaut (M5). 201. */
    public function store(CreerCollectionRequest $request, #[CurrentUser] User $membre): CollectionResource
    {
        // validated() : seulement les champs validés par CreerCollectionRequest (nom, description, est_publique).
        return $this->avecSesPages($membre->collections()->create($request->validated()));
    }

    /** Voir une de mes collections. « Collection $collection » : trouvée par l'id de l'URL (sinon 404). */
    #[Authorize('view', 'collection')]
    public function show(Collection $collection): CollectionResource
    {
        return $this->avecSesPages($collection);
    }

    /** M4 renommer, M5 rendre publique ou privée. */
    #[Authorize('update', 'collection')]
    public function update(ModifierCollectionRequest $request, Collection $collection, Moderation $moderation): CollectionResource
    {
        $collection->update($request->validated());
        $this->verifierSiPublique($collection, $moderation);

        return $this->avecSesPages($collection);
    }

    /**
     * M4 supprimer. 204. Les lignes de collection_pages partent avec elle (cascade) ; les adresses restent,
     * d'autres contenus peuvent les désigner. Ses liens courts et signalements aussi (règle 13, cascade).
     */
    #[Authorize('delete', 'collection')]
    public function destroy(Collection $collection): Response
    {
        $collection->delete();

        return response()->noContent();
    }

    /**
     * M4 · M13 : ranger une page, d'ici ou d'ailleurs. À la fin, ou à « position » : les suivantes se décalent.
     * 200 et non 201 : on modifie la collection, une page rangée n'a pas d'adresse à elle dans l'API.
     */
    #[Authorize('update', 'collection')]
    public function ajouterPage(AjouterPageRequest $request, Collection $collection, Designation $designation, Moderation $moderation): CollectionResource
    {
        $page = $designation->page($request->validated('adresse'), $request->validated('bibliotheque'));
        $position = $request->validated('position');

        // La position est contrôlée dans la transaction de ranger() : le nombre de pages ne change pas entre
        // le contrôle et l'écriture.
        // ranger() nous donne la liste actuelle des pages ($pages) et enregistre la liste qu'on lui renvoie.
        $collection->ranger(function (array $pages) use ($page, $position): array {
            $derniere = count($pages) + 1;
            if ($position !== null && $position > $derniere) {
                throw ErreurApi::parametre('position', "La position doit être comprise entre 1 et $derniere.");
            }
            // array_splice(liste, place, 0, [élément]) insère l'élément à cette place (les positions commencent à 1, les places à 0).
            array_splice($pages, ($position ?? $derniere) - 1, 0, [['adresse_id' => $page->id, 'a_convertir' => false]]);

            return $pages;
        });

        if ($collection->est_publique) {
            $moderation->verifier($page);
        }

        return $this->avecSesPages($collection);
    }

    /**
     * M4 : réordonner. La liste envoyée remplace l'ancienne ; une même page peut y revenir (règle 8). Toutes
     * les adresses sont vérifiées AVANT de toucher à la collection : une seule fausse et rien ne change.
     */
    #[Authorize('update', 'collection')]
    public function rangerPages(RangerPagesRequest $request, Collection $collection, Designation $designation, Moderation $moderation): CollectionResource
    {
        /** @var list<array{adresse: string, bibliotheque?: string|null}> $demandees */
        $demandees = $request->validated('pages');
        $nouvelles = $designation->pages($demandees); // vérifie tout, puis enregistre les adresses

        $collection->ranger(function (array $pages) use ($nouvelles): array {
            // Une page qui restait à convertir après un import (M12) le reste, même déplacée.
            $aConvertir = array_column(array_filter($pages, fn (array $p) => $p['a_convertir']), 'adresse_id');

            // La nouvelle liste, dans l'ordre envoyé.
            return array_map(
                fn ($page) => ['adresse_id' => $page->id, 'a_convertir' => in_array($page->id, $aConvertir, true)],
                $nouvelles,
            );
        });
        $this->verifierSiPublique($collection, $moderation);

        return $this->avecSesPages($collection);
    }

    /** Retirer la page à cette position ; les suivantes remontent d'un rang. Position inconnue : 404. */
    #[Authorize('update', 'collection')]
    public function retirerPage(Collection $collection, string $position): CollectionResource
    {
        $collection->ranger(function (array $pages) use ($position): array {
            // ctype_digit : vrai si le texte ne contient que des chiffres. isset : la place existe-t-elle ?
            if (! ctype_digit($position) || ! isset($pages[(int) $position - 1])) {
                throw ErreurApi::introuvable('position');
            }
            array_splice($pages, (int) $position - 1, 1); // retire 1 élément à cette place

            return $pages;
        });

        return $this->avecSesPages($collection);
    }

    /** load() et pas loadMissing() : les pages viennent peut-être de changer, il faut les relire. */
    private function avecSesPages(Collection $collection): CollectionResource
    {
        return new CollectionResource($collection->load('pages.bibliotheque'));
    }

    /**
     * Étape 3 de la modération : une collection publique est publiée, chacune de ses pages est vérifiée
     * contre les textes bannis. Une page marquée disparaît de la lecture publique, le reste reste visible.
     */
    private function verifierSiPublique(Collection $collection, Moderation $moderation): void
    {
        if (! $collection->est_publique) {
            return;
        }
        // unique('id') : une même page présente deux fois n'est vérifiée qu'une fois.
        foreach ($collection->pages()->with('bibliotheque')->get()->unique('id') as $page) {
            $moderation->verifier($page);
        }
    }
}
