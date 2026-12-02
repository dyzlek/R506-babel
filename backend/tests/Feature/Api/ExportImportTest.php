<?php

/*
 * Issue #29 (M11, M12, règle 20) : exporter ses données, les importer dans une autre bibliothèque.
 */

use App\Babel\Contrat;
use App\Babel\FormatExport;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;

const EXPORT = '/api/v1/app/moi/export';
const IMPORT = '/api/v1/app/moi/import';

/** Une date du fichier, au format du contrat. */
const JOUR = '2026-11-20T10:00:00+00:00';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create(['identifiant' => 'babel-test']);
    $this->membre = User::factory()->create();
});

/** Un fichier d'export valide et vide, venu d'une autre bibliothèque. */
function fichierExport(array $avec = []): array
{
    return [
        'format' => FormatExport::VERSION,
        'exporte_le' => JOUR,
        'bibliotheque' => 'babel-9',
        'profil' => ['pseudo' => 'ada', 'email' => 'ada@example.com', 'cree_le' => JOUR],
        'marque_pages' => [],
        'collections' => [],
        'annotations' => [],
        'votes' => [],
        'recherches' => [],
        'liens_courts' => [],
        ...$avec,
    ];
}

function marquePageExporte(string $adresse = '0-w1-s1-v1:1', string $bibliotheque = 'babel-test', ?string $titre = null): array
{
    return ['bibliotheque' => $bibliotheque, 'adresse' => $adresse, 'titre' => $titre, 'cree_le' => JOUR];
}

/** Donne au membre au moins une donnée de chaque sorte. */
function toutRemplir(User $membre, Bibliotheque $ici): void
{
    $page = Adresse::enregistrer($ici, '0-w1-s1-v1:1');
    MarquePage::factory()->for($membre)->for($page)->create(['titre' => 'Première']);
    Collection::factory()->for($membre)->create(['nom' => 'Vide', 'description' => null]);
    $parcours = Collection::factory()->for($membre)->create(['nom' => 'Parcours']);
    $parcours->pages()->attach($page->id, ['position' => 1]);
    Annotation::factory()->for($membre)->for($page)->create(['contenu' => 'Vu']);
    $membre->pagesVotees()->attach($page->id, ['valeur' => -1]);
    Recherche::factory()->for($membre)->create();
    LienCourt::factory()->parUnMembre($membre)->versUneCollection(Collection::factory()->publique()->create())->create();
    LienCourt::factory()->parUnMembre($membre)->for($page)->create();
    LienCourt::factory()->parUnMembre($membre)->versUneCollection($parcours)->create();
}

describe('M11 : exporter', function () {
    test('un fichier JSON à télécharger, jamais en cache, sans le mot de passe', function () {
        toutRemplir($this->membre, $this->ici);

        // Le contrat décrit le fichier entier (schéma ExportCompte) : Tests\ContratApi vérifie tout le reste.
        $reponse = $this->actingAs($this->membre, 'sanctum')->get(EXPORT)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="babel-export-babel-test-'.now()->format('Y-m-d').'.json"')
            ->assertJsonPath('format', 'babel-export/v1')
            ->assertJsonPath('bibliotheque', 'babel-test')
            ->assertJsonPath('profil.email', $this->membre->email)
            ->assertJsonPath('marque_pages.0.adresse', '0-w1-s1-v1:1')
            ->assertJsonPath('collections.0.description', '')
            ->assertJsonPath('collections.1.pages.0.position', 1)
            ->assertJsonPath('votes.0.valeur', -1)
            ->assertJsonCount(1, 'annotations')
            ->assertJsonCount(1, 'recherches');

        expect($reponse->headers->get('Cache-Control'))->toContain('no-store')
            ->and($reponse->getContent())->not->toContain('password')
            ->and($reponse->getContent())->not->toContain($this->membre->password);
    });

    test('un lien vers une de mes collections donne sa place dans le fichier ; celui vers la collection d\'un autre n\'y est pas', function () {
        toutRemplir($this->membre, $this->ici);

        $this->actingAs($this->membre, 'sanctum')->get(EXPORT)
            ->assertJsonCount(2, 'liens_courts')
            ->assertJsonPath('liens_courts.0.cible.type', 'adresse')
            ->assertJsonPath('liens_courts.1.cible', ['type' => 'collection', 'collection' => 1]); // « Parcours »
    });

    test('un compte vide donne des listes vides', function () {
        $this->actingAs($this->membre, 'sanctum')->get(EXPORT)
            ->assertOk()
            ->assertJsonPath('marque_pages', [])
            ->assertJsonPath('liens_courts', []);
    });
});

describe('M12 : importer', function () {
    test('202 : marque-pages, collections et annotations, les deux dernières privées', function () {
        $this->actingAs($this->membre, 'sanctum')->postJson(IMPORT, fichierExport([
            'marque_pages' => [marquePageExporte(titre: 'A')],
            // « position » donne l'ordre, pas la place dans le fichier : la page 1 est ici la première.
            'collections' => [['nom' => 'Parcours', 'description' => '', 'est_publique' => true, 'cree_le' => JOUR, 'pages' => [
                ['position' => 9, 'bibliotheque' => 'babel-test', 'adresse' => '0-w1-s1-v1:2'],
                ['position' => 4, 'bibliotheque' => 'babel-test', 'adresse' => '0-w1-s1-v1:1'],
            ]]],
            'annotations' => [[
                'bibliotheque' => 'babel-test', 'adresse' => '0-w1-s1-v1:1',
                'contenu' => 'Vu', 'est_publique' => true, 'cree_le' => JOUR, 'maj_le' => JOUR,
            ]],
            'votes' => [['bibliotheque' => 'babel-test', 'adresse' => '0-w1-s1-v1:1', 'valeur' => 1, 'cree_le' => JOUR]],
        ]))
            ->assertAccepted()
            ->assertExactJson([
                'importes' => ['marque_pages' => 1, 'collections' => 1, 'annotations' => 1],
                'fusionnes' => 0,
                'a_convertir' => 0, // tout désigne déjà notre bibliothèque
            ]);

        $collection = $this->membre->collections()->with('pages')->firstOrFail();
        expect($collection->est_publique)->toBeFalse()
            ->and($collection->pages->map->ecriture()->all())->toBe(['0-w1-s1-v1:1', '0-w1-s1-v1:2'])
            ->and($collection->pages->map(fn ($p) => $p->rangement->position)->all())->toBe([1, 2])
            ->and($this->membre->annotations()->firstOrFail()->est_publique)->toBeFalse()
            ->and($this->membre->pagesVotees()->count())->toBe(0); // les votes ne sont pas repris
    });

    test('une page d\'ailleurs garde son origine et reste à convertir', function () {
        $this->actingAs($this->membre, 'sanctum')->postJson(IMPORT, fichierExport([
            'marque_pages' => [marquePageExporte(bibliotheque: 'babel-9'), marquePageExporte()],
        ]))->assertAccepted()->assertJsonPath('a_convertir', 1);

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/marque-pages')
            ->assertJsonPath('elements.*.bibliotheque', ['babel-test', 'babel-9'])
            ->assertJsonPath('elements.*.a_convertir', [false, true]);

        // Gardée par son identifiant, mais « inconnue » : elle n'est pas dans l'annuaire.
        expect(Bibliotheque::query()->connues()->pluck('identifiant')->all())->toBe(['babel-test']);
    });

    test('deux marque-pages sur la même page sont fusionnés, déjà gardés ou en double dans le fichier', function () {
        MarquePage::factory()->for($this->membre)->for(Adresse::enregistrer($this->ici, '0-w1-s1-v1:1'))->create(['titre' => 'Le mien']);

        $this->actingAs($this->membre, 'sanctum')->postJson(IMPORT, fichierExport([
            'marque_pages' => [
                marquePageExporte(titre: 'Celui du fichier'),
                marquePageExporte('0-w1-s1-v1:2'),
                marquePageExporte('0-w1-s1-v1:2'),
            ],
        ]))->assertJsonPath('importes.marque_pages', 1)->assertJsonPath('fusionnes', 2);

        expect($this->membre->marquePages()->oldest('id')->pluck('titre')->all())->toBe(['Le mien', null]);
    });

    test('un fichier hors contrat : toutes ses erreurs d\'un coup, et rien n\'est importé', function () {
        $fichier = fichierExport([
            'marque_pages' => [
                marquePageExporte(),
                [...marquePageExporte('pas-une-adresse'), 'couleur' => 'rouge'], // champ en trop
                marquePageExporte('0-w1-s1-v1'), // un livre entier
            ],
            'votes' => [['bibliotheque' => 'babel-9', 'adresse' => '0-w1-s1-v1:1', 'valeur' => 2, 'cree_le' => 'hier']],
        ]);
        unset($fichier['profil']['email']);

        $reponse = $this->actingAs($this->membre, 'sanctum')->postJson(IMPORT, $fichier)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', [
                'profil.email',
                'marque_pages[1].adresse',
                'marque_pages[1]',
                'marque_pages[2].adresse',
                'votes[0].valeur',
                'votes[0].cree_le',
            ]);

        expect(array_unique($reponse->json('erreurs.*.code')))->toBe(['ERR_INVALID_IMPORT'])
            ->and($this->membre->marquePages()->count())->toBe(0);
    });

    test('un autre format, un corps vide ou qui n\'est pas du JSON : ERR_INVALID_IMPORT', function (string $corps) {
        $this->actingAs($this->membre, 'sanctum')
            ->call('POST', IMPORT, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT');
    })->with([
        'autre format' => fn () => json_encode(fichierExport(['format' => 'babel-export/v2'])),
        'vide' => '',
        'pas du JSON' => '{"format": ',
        'une liste' => '[]',
        'un texte' => '"babel-export/v1"',
    ]);

    test('au-delà de 10 Mo, le fichier est refusé avant même d\'être décodé', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->call('POST', IMPORT, server: ['CONTENT_TYPE' => 'application/json'], content: str_repeat(' ', Contrat::IMPORT_MAX_OCTETS + 1))
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT')
            ->assertJsonPath('erreurs.0.champ', null);
    });

    test('un fichier truqué ne renvoie pas plus de 100 erreurs', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(IMPORT, fichierExport(['marque_pages' => array_fill(0, 500, 'x')]))
            ->assertUnprocessable()
            ->assertJsonCount(100, 'erreurs');
    });

    test('les textes trop longs pour notre base sont coupés, sans casser un caractère accentué', function () {
        $this->actingAs($this->membre, 'sanctum')->postJson(IMPORT, fichierExport([
            'marque_pages' => [marquePageExporte(titre: str_repeat('é', 150))],
            'collections' => [['nom' => str_repeat('é', 150), 'description' => str_repeat('é', 1500), 'est_publique' => false, 'cree_le' => JOUR, 'pages' => []]],
        ]))->assertAccepted();

        // Le contrat limite ces textes : s'ils dépassaient, Tests\ContratApi refuserait ces deux réponses.
        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/marque-pages')
            ->assertJsonPath('elements.0.titre', str_repeat('é', 100));
        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/collections')
            ->assertJsonPath('elements.0.description', str_repeat('é', 1000));
    });

    test('aller-retour : l\'export complet d\'un membre s\'importe chez un autre', function () {
        toutRemplir($this->membre, $this->ici);
        $fichier = $this->actingAs($this->membre, 'sanctum')->get(EXPORT)->json();

        $autre = User::factory()->create();
        $this->actingAs($autre, 'sanctum')->postJson(IMPORT, $fichier)
            ->assertAccepted()
            ->assertJsonPath('importes', ['marque_pages' => 1, 'collections' => 2, 'annotations' => 1]);

        expect($autre->marquePages()->sole()->titre)->toBe('Première')
            ->and($autre->annotations()->sole()->contenu)->toBe('Vu')
            ->and($autre->collections()->pluck('nom')->all())->toBe(['Vide', 'Parcours']);
    });
});
