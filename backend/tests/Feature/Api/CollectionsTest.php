<?php

/*
 * Issue #19 (M4, M5, M13, règle 8) : créer, renommer, rendre publique, supprimer une collection,
 * et y ranger des pages dans l'ordre voulu.
 */

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const COLLECTIONS = '/api/v1/app/moi/collections';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create();
});

/** Une collection du membre, avec ces pages d'ici, dans l'ordre. */
function collectionAvec(User $membre, array $adresses, array $attributs = []): Collection
{
    $collection = Collection::factory()->for($membre)->create($attributs);
    foreach ($adresses as $i => $adresse) {
        $collection->pages()->attach(Adresse::enregistrer(Bibliotheque::locale(), $adresse)->id, ['position' => $i + 1]);
    }

    return $collection;
}

describe('M4 · M5 : créer, renommer, publier, supprimer', function () {
    test('201, vide et privée par défaut', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS, ['nom' => 'Parcours', 'description' => 'Un texte en trois pages'])
            ->assertCreated()
            ->assertJsonPath('nom', 'Parcours')
            ->assertJsonPath('est_publique', false)
            ->assertJsonPath('masquee', false)
            ->assertJsonPath('nombre_pages', 0)
            ->assertJsonPath('pages', []);
    });

    test('sans description, la réponse donne un texte vide, pas null', function () {
        $this->actingAs($this->membre, 'sanctum')->postJson(COLLECTIONS, ['nom' => 'Parcours'])
            ->assertCreated()
            ->assertJsonPath('description', '');
    });

    test('les limites du contrat : nom de 100 caractères, description de 1 000, est_publique booléen', function (array $corps, array $champs) {
        $this->actingAs($this->membre, 'sanctum')->postJson(COLLECTIONS, $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', $champs);
    })->with([
        'nom absent' => [[], ['nom']],
        'nom vide' => [['nom' => ''], ['nom']],
        'tout est faux' => [
            ['nom' => str_repeat('a', 101), 'description' => str_repeat(' ', 1001), 'est_publique' => 'oui'],
            ['nom', 'description', 'est_publique'],
        ],
    ]);

    test('renommer et rendre publique, puis privée (M5)', function () {
        $collection = Collection::factory()->for($this->membre)->create();

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(COLLECTIONS."/{$collection->id}", ['nom' => 'Nouveau nom', 'est_publique' => true])
            ->assertOk()
            ->assertJsonPath('nom', 'Nouveau nom')
            ->assertJsonPath('est_publique', true);

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(COLLECTIONS."/{$collection->id}", ['est_publique' => false])
            ->assertJsonPath('est_publique', false)
            ->assertJsonPath('nom', 'Nouveau nom'); // ce qui n'est pas envoyé ne change pas

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(COLLECTIONS."/{$collection->id}", [])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', [null]);
    });

    test('supprimer : 204, les pages rangées partent, les adresses restent', function () {
        $collection = collectionAvec($this->membre, ['0-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')->deleteJson(COLLECTIONS."/{$collection->id}")->assertNoContent();

        expect(Collection::count())->toBe(0)
            ->and(DB::table('collection_pages')->count())->toBe(0)
            ->and(Adresse::count())->toBe(1);
    });

    test('ma liste ne montre que mes collections, avec leur nombre de pages, sans les pages', function () {
        $mienne = collectionAvec($this->membre, ['0-w1-s1-v1:1']);
        Collection::factory()->publique()->create(); // celle d'un autre, même publique

        $this->actingAs($this->membre, 'sanctum')->getJson(COLLECTIONS)
            ->assertOk()
            ->assertJsonPath('elements.*.id', [(string) $mienne->id])
            ->assertJsonPath('elements.0.nombre_pages', 1)
            ->assertJsonMissingPath('elements.0.pages');
    });
});

describe('règle 8 : une collection est ordonnée', function () {
    test('sans position, la page va à la fin ; avec, elle s\'insère et décale les suivantes', function () {
        $collection = Collection::factory()->for($this->membre)->create();
        $ajouter = fn (array $corps) => $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$collection->id}/pages", $corps);

        $ajouter(['adresse' => '1-w1-s1-v1:1'])->assertOk();
        $ajouter(['adresse' => 'a-w2-s3-v4:5'])->assertOk();
        $ajouter(['adresse' => '2-w1-s1-v1:1', 'position' => 1])->assertOk();
        $ajouter(['adresse' => '3-w1-s1-v1:1', 'position' => 4]) // la dernière position + 1
            ->assertOk()
            ->assertJsonPath('pages.*.adresse', ['2-w1-s1-v1:1', '1-w1-s1-v1:1', 'a-w2-s3-v4:5', '3-w1-s1-v1:1'])
            ->assertJsonPath('pages.*.position', [1, 2, 3, 4])
            ->assertJsonPath('nombre_pages', 4);
    });

    test('une position impossible est refusée, et rien ne change', function (mixed $position) {
        $collection = collectionAvec($this->membre, ['1-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$collection->id}/pages", ['adresse' => '2-w1-s1-v1:1', 'position' => $position])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', ['ERR_INVALID_PARAMETER'])
            ->assertJsonPath('erreurs.*.champ', ['position']);

        expect($collection->pages()->count())->toBe(1);
    })->with(['au-delà de la dernière + 1' => 3, 'zéro' => 0, 'un texte' => '1', 'null' => null]);

    test('une même page peut revenir deux fois', function () {
        $collection = collectionAvec($this->membre, ['0-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$collection->id}/pages", ['adresse' => '0-w1-s1-v1:1'])
            ->assertJsonPath('pages.*.adresse', ['0-w1-s1-v1:1', '0-w1-s1-v1:1']);

        expect(Adresse::count())->toBe(1); // règle 2 : l'adresse n'est enregistrée qu'une fois
    });

    test('réordonner : la liste envoyée remplace la précédente, positions 1, 2 sans trou', function () {
        $collection = collectionAvec($this->membre, ['1-w1-s1-v1:1', '2-w1-s1-v1:1', '3-w1-s1-v1:1']);

        // Inverser et retirer la page du milieu, en un appel.
        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => [
                ['adresse' => '3-w1-s1-v1:1'],
                ['adresse' => '1-w1-s1-v1:1', 'bibliotheque' => $this->ici->identifiant],
            ]])
            ->assertOk()
            ->assertJsonPath('pages.*.adresse', ['3-w1-s1-v1:1', '1-w1-s1-v1:1'])
            ->assertJsonPath('pages.*.position', [1, 2]);
    });

    test('réordonner garde ce qui reste à convertir (M12)', function () {
        $collection = collectionAvec($this->membre, ['1-w1-s1-v1:1', '2-w1-s1-v1:1']);
        DB::table('collection_pages')->where('position', 2)->update(['a_convertir' => true]);

        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => [
                ['adresse' => '2-w1-s1-v1:1'], ['adresse' => '1-w1-s1-v1:1'], ['adresse' => '3-w1-s1-v1:1'],
            ]])
            ->assertJsonPath('pages.*.a_convertir', [true, false, false]);
    });

    test('une liste vide vide la collection', function () {
        $collection = collectionAvec($this->membre, ['0-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => []])
            ->assertOk()
            ->assertJsonPath('pages', []);
    });

    test('une seule adresse fausse et rien ne change ; l\'erreur dit laquelle', function () {
        $collection = collectionAvec($this->membre, ['0-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => [
                ['adresse' => '1-w1-s1-v1:1'],
                ['adresse' => '1-w9-s1-v1:1'], // mur 9 : hors bornes, 404 (ERR_OUT_OF_BOUNDS seul)
            ]])
            ->assertNotFound()
            ->assertJsonPath('erreurs.*.champ', ['pages[1].adresse']);

        expect($collection->pages()->get()->map->ecriture()->all())->toBe(['0-w1-s1-v1:1'])
            ->and(Adresse::count())->toBe(1); // même la bonne adresse n'a pas été enregistrée
    });

    test('une liste mal formée : une erreur par champ, au format pages[n].champ', function () {
        $collection = Collection::factory()->for($this->membre)->create();

        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => [
                ['adresse' => 5],
                ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => 'Pas Valide'],
                ['bibliotheque' => 'babel-7'],
            ]])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', fn (array $champs) => collect($champs)->sort()->values()->all() === [
                'pages[0].adresse', 'pages[1].bibliotheque', 'pages[2].adresse',
            ]);
    });

    test('retirer une page : les suivantes remontent d\'un rang', function () {
        $collection = collectionAvec($this->membre, ['1-w1-s1-v1:1', '2-w1-s1-v1:1', '3-w1-s1-v1:1']);

        $this->actingAs($this->membre, 'sanctum')
            ->deleteJson(COLLECTIONS."/{$collection->id}/pages/2")
            ->assertOk()
            ->assertJsonPath('pages.*.adresse', ['1-w1-s1-v1:1', '3-w1-s1-v1:1'])
            ->assertJsonPath('pages.*.position', [1, 2]);

        foreach (['3', '0', '-1', 'abc', '99999999999999999999'] as $position) {
            $this->actingAs($this->membre, 'sanctum')
                ->deleteJson(COLLECTIONS."/{$collection->id}/pages/{$position}")
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND')
                ->assertJsonPath('erreurs.0.champ', 'position');
        }
        expect($collection->pages()->count())->toBe(2);
    });

    test('ranger une page modifie la collection : elle remonte en tête de ma liste', function () {
        $ancienne = collectionAvec($this->membre, [], ['updated_at' => now()->subDay()]);
        Collection::factory()->for($this->membre)->create(['updated_at' => now()->subHour()]);

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$ancienne->id}/pages", ['adresse' => '0-w1-s1-v1:1'])->assertOk();

        $this->actingAs($this->membre, 'sanctum')->getJson(COLLECTIONS)
            ->assertJsonPath('elements.0.id', (string) $ancienne->id);
    });

    test('règle 4 : un livre entier est refusé', function () {
        $collection = Collection::factory()->for($this->membre)->create();

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$collection->id}/pages", ['adresse' => '0-w1-s1-v1'])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['page']);
    });

    test("M13 : une page d'une autre bibliothèque", function () {
        $ailleurs = Bibliotheque::factory()->create();
        $collection = Collection::factory()->for($this->membre)->create();

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(COLLECTIONS."/{$collection->id}/pages", ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => $ailleurs->identifiant])
            ->assertOk()
            ->assertJsonPath('pages.0.bibliotheque', $ailleurs->identifiant);

        $this->actingAs($this->membre, 'sanctum')
            ->putJson(COLLECTIONS."/{$collection->id}/pages", ['pages' => [['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => 'inconnue']]])
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY')
            ->assertJsonPath('erreurs.0.champ', 'pages[0].bibliotheque');
    });
});

describe("une collection n'est visible et modifiable ici que par son auteur", function () {
    test("404 sur celle d'un autre, privée ou publique, et sans exception pour l'administrateur", function (bool $publique, bool $admin) {
        $autre = Collection::factory()->create(['est_publique' => $publique]);
        $compte = $admin ? User::factory()->admin()->create() : $this->membre;
        $url = COLLECTIONS."/{$autre->id}";

        foreach ([
            ['GET', $url, []],
            ['PATCH', $url, ['nom' => 'x']],
            ['DELETE', $url, []],
            ['POST', "$url/pages", ['adresse' => '0-w1-s1-v1:1']],
            ['PUT', "$url/pages", ['pages' => []]],
            ['DELETE', "$url/pages/1", []],
        ] as [$methode, $chemin, $corps]) {
            $this->actingAs($compte, 'sanctum')->json($methode, $chemin, $corps)
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.champ', 'id');
        }

        expect($autre->fresh()->nom)->not->toBe('x');
    })->with(['privée' => false, 'publique' => true])->with(['un membre' => false, 'un administrateur' => true]);

    test('le membre voit que sa collection, ou une de ses pages, n\'est pas montrée au public', function () {
        $collection = collectionAvec($this->membre, ['0-w1-s1-v1:1', '0-w1-s1-v1:2']);
        $collection->forceFill(['masque_le' => now()])->save();
        Adresse::query()->where('page', 2)
            ->update(['texte_banni_id' => TexteBanni::factory()->for($this->ici, 'origine')->create()->id]);

        $this->actingAs($this->membre, 'sanctum')->getJson(COLLECTIONS."/{$collection->id}")
            ->assertOk()
            ->assertJsonPath('masquee', true)
            ->assertJsonPath('nombre_pages', 2) // masquées comprises
            ->assertJsonPath('pages.*.masquee', [false, true]);
    });
});

test('N+1 : une collection de 20 pages se lit en un nombre fixe de requêtes', function () {
    $collection = collectionAvec($this->membre, array_map(fn ($i) => "{$i}-w1-s1-v1:1", range(1, 20)));

    DB::enableQueryLog();
    $this->actingAs($this->membre, 'sanctum')->getJson(COLLECTIONS."/{$collection->id}")->assertOk();

    // collection, pages (jointure pivot), bibliothèques ; preventLazyLoading lèverait une exception sinon.
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
});
