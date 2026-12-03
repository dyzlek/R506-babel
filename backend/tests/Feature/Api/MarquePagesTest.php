<?php

/*
 * Issue #18 (M2, M3, M13, règle 7) : garder une page, lister, filtrer, renommer, retirer ses marque-pages.
 */

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * Comment lire un fichier de tests (les autres suivent le même modèle) :
 * - beforeEach : lancé avant chaque test ; $this->membre y est rangé pour tous les tests du fichier ;
 * - describe('…') : regroupe des tests sous un titre ;
 * - test('ce qu'on vérifie', fn) : un test. Ses trois temps : préparer (factories), agir (une requête),
 *   vérifier (assert… sur la réponse, expect(…) sur la base) ;
 * - actingAs($membre, 'sanctum') : la requête part comme si ce membre avait envoyé son jeton ;
 * - postJson(url, corps) : envoie une requête HTTP simulée, sans serveur ni réseau ;
 * - assertCreated() = statut 201, assertConflict() = 409 ; assertJsonPath('titre', …) lit un champ du JSON ;
 * - ->with([...]) : relance le même test avec chaque jeu de données (« absent », « null »…).
 */

const MARQUE_PAGES = '/api/v1/app/moi/marque-pages';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create();
});

describe('M2 : garder une page', function () {
    test('201 avec la page, sa bibliothèque et le titre', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, ['adresse' => '1a-w2-s3-v4:5', 'titre' => 'À relire'])
            ->assertCreated()
            ->assertJsonPath('titre', 'À relire')
            ->assertJsonPath('adresse', '1a-w2-s3-v4:5')
            ->assertJsonPath('bibliotheque', $this->ici->identifiant)
            ->assertJsonPath('a_convertir', false);

        expect($this->membre->marquePages()->count())->toBe(1);
    });

    test('le titre est facultatif', function (array $titre) {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1', ...$titre])
            ->assertCreated()
            ->assertJsonPath('titre', null);
    })->with(['absent' => [[]], 'null' => [['titre' => null]]]);

    test('règle 7 : la même page deux fois est refusée proprement (409)', function () {
        $this->actingAs($this->membre, 'sanctum')->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1'])->assertCreated();

        $this->actingAs($this->membre, 'sanctum')->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1'])
            ->assertConflict()
            ->assertExactJson(['erreurs' => [[
                'code' => 'ERR_ALREADY_EXISTS',
                'champ' => 'adresse',
                'message' => 'Cette page est déjà dans vos marque-pages.',
            ]]]);

        expect(MarquePage::query()->count())->toBe(1);
    });

    test('deux membres gardent la même page : une seule adresse enregistrée (règle 2)', function () {
        foreach ([$this->membre, User::factory()->create()] as $membre) {
            $this->actingAs($membre, 'sanctum')->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1'])->assertCreated();
        }

        expect(MarquePage::query()->count())->toBe(2)
            ->and(Adresse::query()->count())->toBe(1);
    });

    test('une adresse invalide renvoie les erreurs de F5', function (string $adresse, int $statut, string $code) {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, ['adresse' => $adresse])
            ->assertStatus($statut)
            ->assertJsonPath('erreurs.0.code', $code);

        expect(MarquePage::query()->count())->toBe(0);
    })->with([
        'vide' => ['', 422, 'ERR_INVALID_ADDRESS_SYNTAX'],
        'zéro de tête' => ['00-w1-s1-v1:1', 422, 'ERR_INVALID_ADDRESS_SYNTAX'],
        'espace au bout : pas de trim()' => ['0-w1-s1-v1:1 ', 422, 'ERR_INVALID_ADDRESS_SYNTAX'],
        'majuscule' => ['A-w1-s1-v1:1', 422, 'ERR_INVALID_HEX_CHARS'],
        'hors limites' => ['0-w5-s1-v1:1', 404, 'ERR_OUT_OF_BOUNDS'],
        'un livre (règle 4)' => ['0-w1-s1-v1', 422, 'ERR_INVALID_ADDRESS_SYNTAX'],
    ]);

    test('une adresse absente, ou qui n\'est pas un texte : ERR_INVALID_PARAMETER', function (array $corps) {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', ['ERR_INVALID_PARAMETER'])
            ->assertJsonPath('erreurs.*.champ', ['adresse']);
    })->with(['absente' => [[]], 'un nombre' => [['adresse' => 12]]]);

    test('M13 : une page d\'une autre bibliothèque du réseau', function () {
        $pair = Bibliotheque::factory()->create(['identifiant' => 'babel-7']);

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => 'babel-7'])
            ->assertCreated()
            ->assertJsonPath('bibliotheque', 'babel-7');

        expect(Adresse::query()->sole()->bibliotheque_id)->toBe($pair->id);
    });

    test('une bibliothèque inconnue : 404 ERR_UNKNOWN_LIBRARY ; mal écrite : 422', function () {
        // Citée par un compte importé, mais absente de l'annuaire : inconnue elle aussi.
        Bibliotheque::factory()->create(['identifiant' => 'jamais-vue', 'vue_annuaire_le' => null]);

        foreach (['inconnue', 'jamais-vue'] as $identifiant) {
            $this->actingAs($this->membre, 'sanctum')
                ->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => $identifiant])
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY')
                ->assertJsonPath('erreurs.0.champ', 'bibliotheque');
        }
        foreach (['Pas Valide', ''] as $identifiant) {
            $this->actingAs($this->membre, 'sanctum')
                ->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1', 'bibliotheque' => $identifiant])
                ->assertUnprocessable()
                ->assertJsonPath('erreurs.*.champ', ['bibliotheque']);
        }

        expect(Adresse::query()->count())->toBe(0);
    });

    test('un titre de plus de 100 caractères est refusé, même fait d\'espaces', function (string $titre) {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(MARQUE_PAGES, ['adresse' => '0-w1-s1-v1:1', 'titre' => $titre])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['titre']);
    })->with(['des lettres' => str_repeat('a', 101), 'des espaces' => str_repeat(' ', 101)]);
});

describe('M3 : lister, renommer, retirer', function () {
    test('la liste ne montre que mes marque-pages, du plus récent au plus ancien, par lots', function () {
        $ancien = MarquePage::factory()->for($this->membre)->create(['created_at' => now()->subDay()]);
        $recent = MarquePage::factory()->for($this->membre)->create();
        MarquePage::factory()->create(); // celui d'un autre membre

        $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES)
            ->assertOk()
            ->assertJsonPath('lot', 1)
            ->assertJsonPath('taille', 20)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('elements.*.id', [(string) $recent->id, (string) $ancien->id]);

        $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES.'?lot=2&taille=1')
            ->assertJsonPath('lot', 2)
            ->assertJsonPath('taille', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('elements.*.id', [(string) $ancien->id]);

        // Après le dernier lot : une liste vide, pas une erreur.
        $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES.'?lot=99')->assertJsonPath('elements', []);
    });

    test('un lot ou une taille mal écrits ou hors limites sont refusés, pas corrigés', function (string $requete, array $champs) {
        $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES.'?'.$requete)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', array_fill(0, count($champs), 'ERR_INVALID_PARAMETER'))
            ->assertJsonPath('erreurs.*.champ', $champs);
    })->with([
        'taille de 51' => ['taille=51', ['taille']],
        'taille nulle et lot nul' => ['taille=0&lot=0', ['lot', 'taille']],
        'lot en lettres' => ['lot=abc', ['lot']],
        'lot vide' => ['lot=', ['lot']],
        'lot plus grand qu\'un entier PHP' => ['lot=99999999999999999999', ['lot']],
        'lot que l\'OFFSET ferait déborder' => ['lot='.PHP_INT_MAX, ['lot']],
        'lot en tableau' => ['lot[]=1', ['lot']],
    ]);

    test('filtres : une bibliothèque, ou un livre (règle 3)', function () {
        $ailleurs = Bibliotheque::factory()->create(['identifiant' => 'babel-7']);
        $garder = fn (Bibliotheque $b, string $adresse) => (string) MarquePage::factory()->for($this->membre)
            ->for(Adresse::enregistrer($b, $adresse))->create()->id;
        $page1 = $garder($this->ici, '0-w1-s1-v1:1');
        $page2 = $garder($this->ici, '0-w1-s1-v1:2');
        $garder($this->ici, '0-w1-s1-v2:1');
        $distante = $garder($ailleurs, '0-w1-s1-v3:1');

        $liste = fn (string $requete) => $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES.'?'.$requete);

        $liste('livre=0-w1-s1-v1')->assertOk()->assertJsonPath('elements.*.id', [$page2, $page1]);
        $liste('bibliotheque=babel-7')->assertJsonPath('elements.*.id', [$distante]);
        $liste('bibliotheque=babel-7&livre=0-w1-s1-v1')->assertJsonPath('total', 0);
        $liste('bibliotheque=inconnue')->assertOk()->assertJsonPath('total', 0);
        $liste('bibliotheque=Pas+Valide')->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['bibliotheque']);
        $liste('livre=0-w1-s1-v1:1')->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['livre']);
        $liste('livre=')->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['livre']);
    });

    test('la liste charge les adresses en un nombre fixe de requêtes (pas de N+1)', function () {
        MarquePage::factory()->count(10)->for($this->membre)->create();

        DB::enableQueryLog();
        $this->actingAs($this->membre, 'sanctum')->getJson(MARQUE_PAGES)->assertOk()->assertJsonCount(10, 'elements');

        // compter + lire les marque-pages + leurs adresses + leurs bibliothèques, que la liste en ait 10 ou 1 000
        $selects = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'select'));
        expect($selects->count())->toBeLessThanOrEqual(4);
    });

    test('renommer, puis retirer le titre avec null', function () {
        $marquePage = MarquePage::factory()->for($this->membre)->create();
        $renommer = fn (array $corps) => $this->actingAs($this->membre, 'sanctum')
            ->patchJson(MARQUE_PAGES."/{$marquePage->id}", $corps);

        $renommer(['titre' => 'Nouveau'])->assertOk()->assertJsonPath('titre', 'Nouveau');
        $renommer(['titre' => null])->assertOk()->assertJsonPath('titre', null);
        $renommer([])->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['titre']);
    });

    test('retirer le sien : 204, l\'adresse reste', function () {
        $marquePage = MarquePage::factory()->for($this->membre)->create();

        $this->actingAs($this->membre, 'sanctum')->deleteJson(MARQUE_PAGES."/{$marquePage->id}")->assertNoContent();

        expect(MarquePage::query()->count())->toBe(0)
            ->and(Adresse::query()->count())->toBe(1);
    });

    test('celui d\'un autre membre ou un inconnu : exactement la même réponse 404', function () {
        $autre = MarquePage::factory()->create();

        $reponses = [];
        foreach ([$autre->id, '999', 'abc', '99999999999999999999'] as $id) {
            $reponses[] = $this->actingAs($this->membre, 'sanctum')
                ->patchJson(MARQUE_PAGES."/{$id}", ['titre' => 'x'])->assertNotFound()->getContent();
            $reponses[] = $this->actingAs($this->membre, 'sanctum')
                ->deleteJson(MARQUE_PAGES."/{$id}")->assertNotFound()->getContent();
        }

        expect(array_unique($reponses))->toHaveCount(1)
            ->and(json_decode($reponses[0])->erreurs[0]->champ)->toBe('id')
            ->and(MarquePage::query()->sole()->titre)->not->toBe('x');
    });
});
