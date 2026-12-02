<?php

/*
 * Issue #20 (M6, V14, règle 9) : annoter une page en public ou en privé, modifier, supprimer,
 * et voir les annotations avec la page. La forme des réponses est vérifiée par Tests\ContratApi.
 */

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const ANNOTATIONS = '/api/v1/app/moi/annotations';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create(['pseudo' => 'ada']);
});

/** Une annotation sur une page d'ici, écrite directement en base. */
function annotationSur(string $adresse, array $attributs = []): Annotation
{
    return Annotation::factory()->create([
        'adresse_id' => Adresse::enregistrer(Bibliotheque::locale(), $adresse)->id,
        ...$attributs,
    ]);
}

describe('M6 : annoter', function () {
    test('201 avec la page, le texte, la visibilité et le pseudo de l\'auteur', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => '1a-w2-s3-v4:5', 'contenu' => 'Un « mot » ici', 'est_publique' => true])
            ->assertCreated()
            ->assertJsonPath('bibliotheque', $this->ici->identifiant)
            ->assertJsonPath('adresse', '1a-w2-s3-v4:5')
            ->assertJsonPath('contenu', 'Un « mot » ici')
            ->assertJsonPath('est_publique', true)
            ->assertJsonPath('masquee', false)
            ->assertJsonPath('a_convertir', false)
            ->assertJsonPath('auteur', ['pseudo' => 'ada'])
            ->assertJsonPath('est_a_moi', true);
    });

    test('règle 9 : 2 000 caractères acceptés, 2 001 refusés (accents comptés comme un caractère)', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => '0-w1-s1-v1:1', 'contenu' => str_repeat('é', 2000), 'est_publique' => false])
            ->assertCreated();

        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => '0-w1-s1-v1:1', 'contenu' => str_repeat('é', 2001), 'est_publique' => false])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['contenu']);
    });

    test('le texte est gardé tel quel, espaces du bord compris', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => '0-w1-s1-v1:1', 'contenu' => "  en retrait\n", 'est_publique' => false])
            ->assertCreated()
            ->assertJsonPath('contenu', "  en retrait\n");
    });

    test('toutes les erreurs arrivent d\'un coup, adresse (F5) comprise', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => 'ABC-w9-s1-v1:1', 'contenu' => '   ', 'est_publique' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', ['ERR_INVALID_HEX_CHARS', 'ERR_OUT_OF_BOUNDS', 'ERR_INVALID_PARAMETER', 'ERR_INVALID_PARAMETER'])
            ->assertJsonPath('erreurs.*.champ', ['hexagone', 'mur', 'contenu', 'est_publique']);
    });

    test('règle 4 : un livre entier ne s\'annote pas', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(ANNOTATIONS, ['adresse' => '0-w1-s1-v1', 'contenu' => 'x', 'est_publique' => true])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX')
            ->assertJsonPath('erreurs.0.champ', 'page');
    });

    test('modifier le texte puis rendre privée : seul ce qui est envoyé change', function () {
        $annotation = annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true]);

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(ANNOTATIONS."/{$annotation->id}", ['contenu' => 'Corrigé'])
            ->assertOk()
            ->assertJsonPath('contenu', 'Corrigé')
            ->assertJsonPath('est_publique', true);

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(ANNOTATIONS."/{$annotation->id}", ['est_publique' => false])
            ->assertJsonPath('est_publique', false)
            ->assertJsonPath('contenu', 'Corrigé');
    });

    test('modifier sans rien envoyer est refusé, sur aucun champ précis', function (array $corps) {
        $annotation = annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id]);

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(ANNOTATIONS."/{$annotation->id}", $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', [null]);
    })->with(['corps vide' => [[]], 'champ inconnu' => [['adresse' => '0-w1-s1-v1:2']]]);

    test('réécrire une annotation masquée ne la fait pas réapparaître', function () {
        $annotation = annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true]);
        $annotation->forceFill(['masque_le' => now()])->save();

        $this->actingAs($this->membre, 'sanctum')
            ->patchJson(ANNOTATIONS."/{$annotation->id}", ['contenu' => 'Autre chose', 'masque_le' => null])
            ->assertOk()
            ->assertJsonPath('masquee', true);
    });

    test('supprimer : 204, ses signalements partent avec elle', function () {
        $annotation = annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true]);
        Signalement::factory()->create(['annotation_id' => $annotation->id, 'collection_id' => null, 'lien_court_id' => null]);

        $this->actingAs($this->membre, 'sanctum')->deleteJson(ANNOTATIONS."/{$annotation->id}")->assertNoContent();

        expect(Annotation::count())->toBe(0)->and(Signalement::count())->toBe(0);
    });

    test('ma liste : les miennes seulement, publiques et privées', function () {
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => false]);
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true]);
        annotationSur('0-w1-s1-v1:1', ['est_publique' => true]); // d'un autre

        $this->actingAs($this->membre, 'sanctum')->getJson(ANNOTATIONS)
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('elements.*.est_a_moi', [true, true]);
    });

    test("404 sur l'annotation d'un autre, même publique, même pour l'admin", function () {
        $autre = annotationSur('0-w1-s1-v1:1', ['est_publique' => true]);

        foreach ([$this->membre, User::factory()->admin()->create()] as $compte) {
            $this->actingAs($compte, 'sanctum')->patchJson(ANNOTATIONS."/{$autre->id}", ['contenu' => 'x'])
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND')
                ->assertJsonPath('erreurs.0.champ', 'id');
            $this->actingAs($compte, 'sanctum')->deleteJson(ANNOTATIONS."/{$autre->id}")->assertNotFound();
        }

        expect($autre->fresh()->contenu)->not->toBe('x');
    });
});

describe('V14 : les annotations d\'une page, avec la page', function () {
    test('un visiteur voit les publiques et non masquées, avec le pseudo et sans l\'email', function () {
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true, 'contenu' => 'visible']);
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => false, 'contenu' => 'privée']);
        annotationSur('0-w1-s1-v1:1', ['est_publique' => true, 'contenu' => 'masquée'])->forceFill(['masque_le' => now()])->save();
        annotationSur('0-w1-s1-v1:2', ['est_publique' => true, 'contenu' => 'autre page']);

        $reponse = $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
            ->assertOk()
            ->assertJsonPath('annotations.*.contenu', ['visible'])
            ->assertJsonPath('annotations.0.auteur', ['pseudo' => 'ada'])
            ->assertJsonPath('annotations.0.est_a_moi', false);

        expect($reponse->getContent())->not->toContain($this->membre->email);
    });

    test('un membre voit en plus toutes les siennes, privées et masquées, mais pas celles des autres', function () {
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => false, 'contenu' => 'ma privée']);
        annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true, 'contenu' => 'ma masquée'])
            ->forceFill(['masque_le' => now()])->save();
        annotationSur('0-w1-s1-v1:1', ['est_publique' => false, 'contenu' => 'privée d\'un autre']);

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
            ->assertJsonPath('annotations.*.contenu', ['ma masquée', 'ma privée']) // la plus récente d'abord
            ->assertJsonPath('annotations.*.masquee', [true, false]);
    });

    test('règle 18 : sur une page qui contient un texte banni, seul l\'auteur voit la sienne, marquée masquée', function () {
        $annotation = annotationSur('0-w1-s1-v1:1', ['user_id' => $this->membre->id, 'est_publique' => true]);
        $banni = TexteBanni::factory()->for($this->ici, 'origine')->create();
        Adresse::query()->whereKey($annotation->adresse_id)->update(['texte_banni_id' => $banni->id]);

        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertOk()->assertJsonPath('annotations', []);
        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
            ->assertJsonPath('annotations.*.masquee', [true]);
    });

    test('V18 : le serveur montre encore ce que j\'ai signalé, c\'est l\'application web qui le retire', function () {
        $annotation = annotationSur('0-w1-s1-v1:1', ['est_publique' => true]);
        Signalement::factory()->create([
            'annotation_id' => $annotation->id, 'collection_id' => null, 'lien_court_id' => null,
            'auteur_id' => $this->membre->id,
        ]);

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/pages/0-w1-s1-v1:1')
            ->assertJsonCount(1, 'annotations');
    });

    test('N+1 : 20 annotations en un nombre fixe de requêtes', function () {
        foreach (range(1, 20) as $i) {
            annotationSur('0-w1-s1-v1:1', ['est_publique' => true]);
        }

        DB::enableQueryLog();
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertOk()->assertJsonCount(20, 'annotations');

        // quota A10 (lu une fois puis gardé en cache), bibliothèque locale, compteur du jour, adresse et son
        // score, annotations, auteurs, adresses, bibliothèques
        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(8);
    });
});
