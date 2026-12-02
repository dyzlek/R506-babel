<?php

/*
 * Issue #22 (V17, V18, règles 13 à 15) : signaler un contenu publié, retrouver ses signalements.
 */

use App\Enums\StatutSignalement;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const SIGNALEMENTS = '/api/v1/app/signalements';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create();
});

/** Le corps d'un signalement. */
function signalerCible(string $type, string|int $id, string $motif = 'Insultes'): array
{
    return ['cible' => ['type' => $type, 'id' => (string) $id], 'motif' => $motif];
}

describe('V17 : signaler', function () {
    test('un visiteur signale une annotation publique : sans auteur (règle 13), en attente', function () {
        $annotation = Annotation::factory()->publique()->create();

        $this->postJson(SIGNALEMENTS, signalerCible('annotation', $annotation->id))
            ->assertCreated()
            ->assertJsonPath('cible', ['type' => 'annotation', 'id' => (string) $annotation->id])
            ->assertJsonPath('motif', 'Insultes')
            ->assertJsonPath('statut', 'en_attente');

        $signalement = Signalement::query()->sole();
        expect($signalement->auteur_id)->toBeNull()
            ->and($signalement->annotation_id)->toBe($annotation->id)
            ->and($signalement->statut)->toBe(StatutSignalement::EnAttente);
    });

    test('un membre signale une collection publique, puis un lien court par son slug', function () {
        $collection = Collection::factory()->publique()->create();
        $lien = LienCourt::factory()->create();

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(SIGNALEMENTS, signalerCible('collection', $collection->id))
            ->assertCreated()
            ->assertJsonPath('cible', ['type' => 'collection', 'id' => (string) $collection->id]);
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(SIGNALEMENTS, signalerCible('lien_court', $lien->slug))
            ->assertCreated()
            ->assertJsonPath('cible', ['type' => 'lien_court', 'id' => $lien->slug]);

        expect(Signalement::query()->where('auteur_id', $this->membre->id)->count())->toBe(2);
    });

    test('un membre qui signale deux fois : 200 avec son premier signalement, pas de doublon', function () {
        $annotation = Annotation::factory()->publique()->create();
        $signaler = fn (string $motif) => $this->actingAs($this->membre, 'sanctum')
            ->postJson(SIGNALEMENTS, signalerCible('annotation', $annotation->id, $motif));

        $premier = $signaler('Le premier motif')->assertCreated()->json('id');
        $signaler('Un autre motif')
            ->assertOk()
            ->assertJsonPath('id', $premier)
            ->assertJsonPath('motif', 'Le premier motif');

        expect(Signalement::query()->count())->toBe(1);
    });

    test('deux visiteurs comptent chacun : sans compte, rien ne dit que c\'est la même personne', function () {
        $annotation = Annotation::factory()->publique()->create();

        foreach (range(1, 2) as $i) {
            $this->postJson(SIGNALEMENTS, signalerCible('annotation', $annotation->id))->assertCreated();
        }

        expect(Signalement::query()->count())->toBe(2);
    });

    test('les champs manquants ou mal formés sont refusés', function (array $corps, array $champs) {
        $this->postJson(SIGNALEMENTS, $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', $champs);
    })->with([
        'rien : une seule erreur pour la cible' => [[], ['cible', 'motif']],
        'une page ne se signale pas' => [['cible' => ['type' => 'page', 'id' => '1'], 'motif' => 'x'], ['cible.type']],
        'id en nombre' => [['cible' => ['type' => 'annotation', 'id' => 1], 'motif' => 'x'], ['cible.id']],
        'motif vide' => [signalerCible('annotation', 1, ''), ['motif']],
        'motif de 501 caractères' => [signalerCible('annotation', 1, str_repeat('é', 501)), ['motif']],
    ]);

    test('un motif de 500 caractères accentués passe', function () {
        $this->postJson(SIGNALEMENTS, signalerCible('annotation', Annotation::factory()->publique()->create()->id, str_repeat('é', 500)))
            ->assertCreated();
    });

    // Paramètre typé Closure : Pest passe la fonction telle quelle, on l'appelle dans le test (base prête).
    test('seul un contenu visible par un visiteur se signale : sinon, la même réponse 404 qu\'un inconnu', function (Closure $preparer) {
        [$type, $id] = $preparer();
        $inconnu = $this->postJson(SIGNALEMENTS, signalerCible($type, '999'))->assertNotFound()->getContent();

        // Même son auteur, qui le voit encore, ne peut pas le signaler.
        $this->actingAs($this->membre, 'sanctum');

        expect($this->postJson(SIGNALEMENTS, signalerCible($type, $id))->assertNotFound()->getContent())->toBe($inconnu)
            ->and(json_decode($inconnu)->erreurs[0]->champ)->toBe('id')
            ->and(Signalement::query()->count())->toBe(0);
    })->with([
        'annotation privée' => fn () => ['annotation', Annotation::factory()
            ->for(User::query()->first())->create(['est_publique' => false])->id],
        'annotation masquée' => fn () => ['annotation', Annotation::factory()->publique()->create(['masque_le' => now()])->id],
        'annotation sur une page cachée' => fn () => ['annotation', Annotation::factory()->publique()
            ->for(Adresse::factory()->state(['texte_banni_id' => TexteBanni::factory()]))->create()->id],
        'collection privée' => fn () => ['collection', Collection::factory()->create()->id],
        'collection masquée' => fn () => ['collection', Collection::factory()->publique()->create(['masque_le' => now()])->id],
        'lien court masqué' => fn () => ['lien_court', LienCourt::factory()->create(['masque_le' => now()])->slug],
        'lien court désigné par son numéro et pas son slug' => fn () => ['lien_court', LienCourt::factory()->create()->id],
    ]);

    test('A10 : signaler partage le quota des publications avec les liens courts (60 par minute)', function () {
        $annotation = Annotation::factory()->publique()->create();

        foreach (range(1, 60) as $i) {
            $this->postJson(SIGNALEMENTS, signalerCible('annotation', $annotation->id))->assertCreated();
        }

        $this->postJson(SIGNALEMENTS, signalerCible('annotation', $annotation->id))->assertTooManyRequests();
        $this->postJson('/api/v1/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1']])
            ->assertTooManyRequests();
    });
});

describe('V18 : mes signalements', function () {
    test('seulement les miens, du plus récent au plus ancien, avec leur statut', function () {
        $lien = LienCourt::factory()->create();
        $ancien = Signalement::factory()->create(['auteur_id' => $this->membre->id, 'created_at' => now()->subDay()]);
        $recent = Signalement::factory()->create([
            'auteur_id' => $this->membre->id, 'annotation_id' => null, 'lien_court_id' => $lien->id,
            'statut' => StatutSignalement::Rejete,
        ]);
        Signalement::factory()->create(); // celui d'un visiteur

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/signalements')
            ->assertOk()
            ->assertJsonPath('elements.*.id', [(string) $recent->id, (string) $ancien->id])
            ->assertJsonPath('elements.0.cible', ['type' => 'lien_court', 'id' => $lien->slug])
            ->assertJsonPath('elements.0.statut', 'rejete')
            ->assertJsonPath('elements.1.statut', 'en_attente');
    });

    test('N+1 : 10 signalements de liens courts en un nombre fixe de requêtes', function () {
        foreach (range(1, 10) as $i) {
            Signalement::factory()->create([
                'auteur_id' => $this->membre->id, 'annotation_id' => null,
                'lien_court_id' => LienCourt::factory()->create()->id,
            ]);
        }

        DB::enableQueryLog();
        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/signalements')
            ->assertOk()->assertJsonCount(10, 'elements');

        // compter, lire les signalements, puis leurs liens courts
        $selects = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'select'));
        expect($selects->count())->toBeLessThanOrEqual(3);
    });
});
