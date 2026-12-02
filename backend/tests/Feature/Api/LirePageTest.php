<?php

use App\Babel\Validateur;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\Http;

// V1 · B1 : lire une page par son adresse, sans compte.
// - GET /api/v1/pages/{adresse}, pour les autres bibliothèques : la page, rien d'autre ;
// - GET /api/v1/app/pages/{adresse}, pour l'application web : la page et ce que nos membres y ont laissé.
// Les annotations d'une page (V14) sont testées dans AnnotationsTest.
// Référence : docs/contrat/openapi.yaml, et docs/cahier-des-charges.md, livrable 2, F1.

describe('les deux portes lisent la même page', function () {
    it('renvoie notre bibliothèque, l\'adresse et les 3 200 caractères du moteur', function (string $porte) {
        $this->getJson($porte.'/0-w1-s1-v1:1')
            ->assertOk()
            ->assertJsonPath('bibliotheque', Bibliotheque::locale()->identifiant)
            ->assertJsonPath('adresse', '0-w1-s1-v1:1')
            ->assertJsonPath('texte', app(Moteur::class)->lire('0-w1-s1-v1:1'));
    });

    it('lit la page unique du dernier hexagone (adresse de plus de 3 000 caractères)', function (string $porte) {
        $adresse = Validateur::dernierHexagone().'-w1-s1-v1:1';

        $this->getJson($porte.'/'.$adresse)->assertOk()->assertJsonPath('adresse', $adresse);
    });

    it('accepte le « : » encodé dans l\'URL', function (string $porte) {
        $this->getJson($porte.'/0-w1-s1-v1%3A1')->assertOk()->assertJsonPath('adresse', '0-w1-s1-v1:1');
    });
})->with(['porte réseau' => '/api/v1/pages', 'porte application' => '/api/v1/app/pages']);

it('répond 422 au format commun pour une adresse mal écrite', function (string $chemin, array $codes, array $champs) {
    foreach (['/api/v1/pages/', '/api/v1/app/pages/'] as $porte) {
        $this->getJson($porte.$chemin)
            ->assertStatus(422)
            ->assertJsonPath('erreurs.*.code', $codes)
            ->assertJsonPath('erreurs.*.champ', $champs);
    }
})->with([
    'zéro devant le mur' => ['0-w04-s1-v1:1', ['ERR_INVALID_ADDRESS_SYNTAX'], ['mur']],
    'hexagone en majuscules' => ['ABC-w1-s1-v1:1', ['ERR_INVALID_HEX_CHARS'], ['hexagone']],
    'espace final' => ['0-w1-s1-v1:1%20', ['ERR_INVALID_ADDRESS_SYNTAX'], ['page']],
    'saut de ligne final' => ['0-w1-s1-v1:1%0A', ['ERR_INVALID_ADDRESS_SYNTAX'], ['page']],
    'plusieurs erreurs' => ['Ab-w9-s1-v1:01', ['ERR_INVALID_HEX_CHARS', 'ERR_OUT_OF_BOUNDS', 'ERR_INVALID_ADDRESS_SYNTAX'], ['hexagone', 'mur', 'page']],
    'texte quelconque' => ['bonjour', ['ERR_INVALID_ADDRESS_SYNTAX'], ['adresse']],
    'un livre : on lit une page' => ['0-w1-s1-v1', ['ERR_INVALID_ADDRESS_SYNTAX'], ['page']],
]);

it('répond 404 pour une adresse bien écrite qui n\'existe pas', function (string $adresse) {
    foreach (['/api/v1/pages/', '/api/v1/app/pages/'] as $porte) {
        $this->getJson($porte.$adresse)
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
    }
})->with([
    'page 411' => '0-w1-s1-v1:411',
    'après la page unique du dernier hexagone' => fn () => Validateur::dernierHexagone().'-w1-s1-v1:2',
]);

it('renvoie un texte de 3 200 caractères pris dans les 29 symboles, toujours le même', function () {
    $texte = $this->getJson('/api/v1/pages/k3x-w2-s4-v17:205')->json('texte');

    expect($texte)->toHaveLength(Moteur::LONGUEUR_PAGE)
        ->toMatch('/^['.preg_quote(Moteur::ALPHABET, '/').']+$/')
        ->and($this->getJson('/api/v1/pages/k3x-w2-s4-v17:205')->json('texte'))->toBe($texte);
});

it('porte réseau : la page et rien d\'autre', function () {
    $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertExactJsonStructure(['bibliotheque', 'adresse', 'texte']);
});

describe('porte application : ce qu\'on affiche autour de la page', function () {
    beforeEach(function () {
        $this->ici = Bibliotheque::factory()->locale()->create();
    });

    it('donne à un visiteur le livre et le score, sans vote ni marque-page', function () {
        $page = Adresse::enregistrer($this->ici, '1a-w2-s3-v4:5');
        MarquePage::factory()->for($page)->create();
        User::factory()->create()->pagesVotees()->attach($page->id, ['valeur' => 1]);

        $this->getJson('/api/v1/app/pages/1a-w2-s3-v4:5')
            ->assertOk()
            ->assertJsonPath('adresse_livre', '1a-w2-s3-v4')
            ->assertJsonPath('score', 2)
            ->assertJsonPath('mon_vote', null)
            ->assertJsonPath('marque_page', null)
            ->assertJsonPath('annotations', []);
    });

    it('donne à un membre son vote et son marque-page, pas ceux des autres', function () {
        $page = Adresse::enregistrer($this->ici, '1a-w2-s3-v4:5');
        $membre = User::factory()->create();
        $marquePage = MarquePage::factory()->for($page)->for($membre)->create(['titre' => 'À relire']);
        $membre->pagesVotees()->attach($page->id, ['valeur' => -1]);

        $this->actingAs($membre, 'sanctum')->getJson('/api/v1/app/pages/1a-w2-s3-v4:5')
            ->assertJsonPath('mon_vote', -1)
            ->assertJsonPath('marque_page', ['id' => (string) $marquePage->id, 'titre' => 'À relire']);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/app/pages/1a-w2-s3-v4:5')
            ->assertJsonPath('mon_vote', null)
            ->assertJsonPath('marque_page', null);
    });

    it('lire une page n\'enregistre pas son adresse', function () {
        $this->getJson('/api/v1/app/pages/1a-w2-s3-v4:5')->assertOk();

        expect(Adresse::query()->count())->toBe(0);
    });

    it('avec ?bibliotheque= : la nôtre est lue, une inconnue donne 404, une mal écrite 422', function () {
        $lire = fn (string $bibliotheque) => $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque='.$bibliotheque);

        $lire($this->ici->identifiant)->assertOk();
        $lire('inconnue')->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
        $lire('Pas+Valide')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'bibliotheque');
    });

    it('la page d\'un pair qui ne répond pas donne 502, jamais notre texte à la place', function () {
        Bibliotheque::factory()->create(['identifiant' => 'babel-7', 'url_actuelle' => 'https://babel-7.test', 'etat' => 'en_ligne']);
        Http::fake(['babel-7.test/*' => Http::failedConnection()]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1?bibliotheque=babel-7')
            ->assertStatus(502)
            ->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE')
            ->assertJsonMissingPath('texte');
        // L'adresse se contrôle avant tout appel réseau : les bornes sont les mêmes dans toutes les bibliothèques.
        $this->getJson('/api/v1/app/pages/0-w9-s1-v1:1?bibliotheque=babel-7')->assertNotFound();
    });
});
