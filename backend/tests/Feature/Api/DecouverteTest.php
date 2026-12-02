<?php

/*
 * Issue #27 (V13, B3, B4, M7, règle 10) : collections publiques, votes et pages populaires.
 */

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create(['pseudo' => 'autrice']);
});

/** Marque une adresse comme contenant un texte banni appliqué ici. */
function bannir(Adresse $adresse): Adresse
{
    $banni = TexteBanni::factory()->for(Bibliotheque::locale(), 'origine')->create();
    $adresse->forceFill(['texte_banni_id' => $banni->id])->save();

    return $adresse;
}

describe('V13 · B3 : collections publiques, lues par un visiteur ou une autre bibliothèque', function () {
    test('seulement les publiques et non masquées, sans leur auteur ni leurs pages', function () {
        $publique = Collection::factory()->publique()->for($this->membre)->create(['nom' => 'À lire']);
        Collection::factory()->for($this->membre)->create(); // privée
        Collection::factory()->publique()->create()->forceFill(['masque_le' => now()])->save();

        $reponse = $this->getJson('/api/v1/collections')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('elements.0.id', (string) $publique->id)
            ->assertJsonPath('elements.0.nombre_pages', 0)
            ->assertJsonMissingPath('elements.0.pages');

        expect($reponse->getContent())
            ->not->toContain('autrice')
            ->not->toContain($this->membre->email);
    });

    test('la plus récemment modifiée d\'abord', function () {
        $ancienne = Collection::factory()->publique()->create(['updated_at' => now()->subDay()]);
        $recente = Collection::factory()->publique()->create();

        $this->getJson('/api/v1/collections')
            ->assertJsonPath('elements.*.id', [(string) $recente->id, (string) $ancienne->id]);
    });

    test('privée, masquée ou inconnue : exactement la même réponse 404', function () {
        $privee = Collection::factory()->for($this->membre)->create();
        $masquee = Collection::factory()->publique()->create();
        $masquee->forceFill(['masque_le' => now()])->save();

        $reponses = array_map(
            fn (string $id) => $this->getJson("/api/v1/collections/{$id}")->assertNotFound()->getContent(),
            [(string) $privee->id, (string) $masquee->id, '999', 'abc', '99999999999999999999'],
        );

        expect(array_unique($reponses))->toHaveCount(1)
            ->and(json_decode($reponses[0])->erreurs[0]->champ)->toBe('id');
    });

    test('règle 18 : une page marquée d\'un texte banni disparaît, et n\'est plus comptée', function () {
        $collection = Collection::factory()->publique()->create();
        foreach (['0-w1-s1-v1:1', '0-w1-s1-v1:2', '0-w1-s1-v1:3'] as $i => $adresse) {
            $collection->pages()->attach(Adresse::enregistrer($this->ici, $adresse)->id, ['position' => $i + 1]);
        }
        bannir(Adresse::query()->where('page', 2)->sole());

        $this->getJson("/api/v1/collections/{$collection->id}")
            ->assertOk()
            ->assertJsonPath('pages.*.adresse', ['0-w1-s1-v1:1', '0-w1-s1-v1:3'])
            ->assertJsonPath('nombre_pages', 2);
        $this->getJson('/api/v1/collections')->assertJsonPath('elements.0.nombre_pages', 2);
    });

    test('N+1 : 20 collections en un nombre fixe de requêtes', function () {
        Collection::factory()->count(20)->publique()->create();

        DB::enableQueryLog();
        $this->getJson('/api/v1/collections')->assertOk()->assertJsonCount(20, 'elements');

        // le quota A10, le comptage du lot, les collections avec leur nombre de pages
        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);
    });
});

describe('M7 : voter', function () {
    test('voter, changer d\'avis, retirer : un seul vote par page (règle 10), le score est renvoyé', function () {
        MarquePage::factory()->for(Adresse::enregistrer($this->ici, '0-w1-s1-v1:1'))->create(); // compte dans le score
        $url = '/api/v1/app/pages/0-w1-s1-v1:1/vote';
        $this->actingAs($this->membre, 'sanctum');

        $this->putJson($url, ['valeur' => 1])->assertOk()->assertExactJson([
            'bibliotheque' => $this->ici->identifiant,
            'adresse' => '0-w1-s1-v1:1',
            'mon_vote' => 1,
            'score' => 2,
        ]);
        $this->putJson($url, ['valeur' => -1])->assertJsonPath('mon_vote', -1)->assertJsonPath('score', 0);
        expect(DB::table('votes')->count())->toBe(1);

        $this->deleteJson($url)->assertOk()->assertJsonPath('mon_vote', null)->assertJsonPath('score', 1);
        $this->deleteJson($url)->assertOk()->assertJsonPath('mon_vote', null); // sans vote : la même réponse
        expect(DB::table('votes')->count())->toBe(0);
    });

    test('la valeur est le nombre 1 ou −1, rien d\'autre', function (mixed $valeur) {
        $this->actingAs($this->membre, 'sanctum')
            ->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote', ['valeur' => $valeur])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['valeur']);
    })->with(['5' => 5, 'zéro' => 0, 'le texte « 1 »' => '1', 'vrai' => true, 'null' => null]);

    test('jamais un livre, ni une adresse fausse', function () {
        $this->actingAs($this->membre, 'sanctum');

        $this->putJson('/api/v1/app/pages/0-w1-s1-v1/vote', ['valeur' => 1])
            ->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'page');
        $this->deleteJson('/api/v1/app/pages/0-w9-s1-v1:1/vote')
            ->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');

        expect(Adresse::query()->count())->toBe(0);
    });

    test('M13 : voter pour la page d\'une autre bibliothèque, sans toucher à la nôtre', function () {
        Bibliotheque::factory()->create(['identifiant' => 'babel-7']);
        $this->actingAs($this->membre, 'sanctum');

        $this->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote?bibliotheque=babel-7', ['valeur' => 1])
            ->assertOk()
            ->assertJsonPath('bibliotheque', 'babel-7')
            ->assertJsonPath('score', 1);
        $this->putJson('/api/v1/app/pages/0-w1-s1-v1:1/vote?bibliotheque=inconnue', ['valeur' => 1])
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');

        // La même adresse ici est une autre page (chaque clé donne d'autres textes) : elle n'a pas de vote.
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertJsonPath('mon_vote', null)->assertJsonPath('score', 0);
    });

    test('mes votes : seulement les miens, du plus récent au plus ancien', function () {
        $a = Adresse::enregistrer($this->ici, '0-w1-s1-v1:1');
        $b = Adresse::enregistrer($this->ici, '0-w1-s1-v1:2');
        DB::table('votes')->insert([
            ['user_id' => $this->membre->id, 'adresse_id' => $a->id, 'valeur' => 1, 'created_at' => now()],
            ['user_id' => $this->membre->id, 'adresse_id' => $b->id, 'valeur' => -1, 'created_at' => now()->subDay()],
            ['user_id' => User::factory()->create()->id, 'adresse_id' => $a->id, 'valeur' => -1, 'created_at' => now()],
        ]);

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/votes')
            ->assertOk()
            ->assertJsonPath('elements.*.adresse', ['0-w1-s1-v1:1', '0-w1-s1-v1:2'])
            ->assertJsonPath('elements.*.valeur', [1, -1]);
    });
});

describe('B4 : pages populaires', function () {
    test('score = votes + marque-pages, du plus haut au plus bas, pages d\'ailleurs comprises', function () {
        $a = Adresse::enregistrer($this->ici, '0-w1-s1-v1:1');
        $b = Adresse::enregistrer($this->ici, '0-w1-s1-v1:2');
        $ailleurs = Adresse::enregistrer(Bibliotheque::factory()->create(['identifiant' => 'babel-7']), '0-w1-s1-v1:1');
        foreach (User::factory()->count(3)->create() as $u) {
            $u->pagesVotees()->attach($b->id, ['valeur' => 1]);
        }
        $this->membre->pagesVotees()->attach($a->id, ['valeur' => -1]);
        MarquePage::factory()->count(2)->for($a)->create();
        MarquePage::factory()->count(2)->for($ailleurs)->create();

        $this->getJson('/api/v1/pages-populaires')
            ->assertOk()
            ->assertExactJson(['elements' => [
                ['bibliotheque' => $this->ici->identifiant, 'adresse' => '0-w1-s1-v1:2', 'score' => 3],
                ['bibliotheque' => 'babel-7', 'adresse' => '0-w1-s1-v1:1', 'score' => 2],
                ['bibliotheque' => $this->ici->identifiant, 'adresse' => '0-w1-s1-v1:1', 'score' => 1],
            ]]);

        $this->getJson('/api/v1/pages-populaires?taille=1')->assertJsonCount(1, 'elements');
        $this->getJson('/api/v1/pages-populaires?taille=51')->assertUnprocessable();
    });

    test('ni une page marquée d\'un texte banni, ni un livre, ni une page sans vote ni marque-page', function () {
        $bannie = bannir(Adresse::enregistrer($this->ici, '0-w1-s1-v1:3'));
        $this->membre->pagesVotees()->attach($bannie->id, ['valeur' => 1]);
        Adresse::enregistrer($this->ici, '0-w1-s1-v1');
        Adresse::enregistrer($this->ici, '0-w1-s1-v1:4');

        $this->getJson('/api/v1/pages-populaires')->assertOk()->assertExactJson(['elements' => []]);
    });
});
