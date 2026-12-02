<?php

/*
 * Issue #21 (V11, V12, règle 11) : créer, ouvrir, retrouver et supprimer un lien court vers une page, un
 * livre ou une collection.
 */

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;

const LIENS = '/api/v1/app/liens-courts';

beforeEach(function () {
    $this->ici = Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create();
});

/** Le corps d'une création vers une page ou un livre. */
function versAdresse(string $adresse, array $plus = []): array
{
    return ['cible' => ['type' => 'adresse', 'adresse' => $adresse], ...$plus];
}

describe('V11 : créer un lien court', function () {
    test('un visiteur crée un lien vers une page : pas d\'auteur, expire dans 30 jours', function () {
        $passage = substr(app(Moteur::class)->lire('1a-w2-s3-v4:5'), 100, 20);

        $reponse = $this->postJson(LIENS, versAdresse('1a-w2-s3-v4:5', ['passage' => $passage]))
            ->assertCreated()
            ->assertJsonPath('cible', [
                'type' => 'adresse',
                'bibliotheque' => $this->ici->identifiant,
                'adresse' => '1a-w2-s3-v4:5',
                'niveau' => 'page',
            ])
            ->assertJsonPath('passage', $passage)
            ->assertJsonPath('visites', 0);

        $lien = LienCourt::query()->sole();
        expect($lien->user_id)->toBeNull()
            ->and($lien->expire_le?->isSameDay(now()->addDays(30)))->toBeTrue()
            ->and($reponse->json('slug'))->toBe($lien->slug)
            ->and($lien->slug)->toMatch('/\A[a-km-np-z2-9]{8}\z/'); // ni l, ni o, ni 0, ni 1
    });

    test('un membre, reconnu par son jeton, crée un lien qui n\'expire pas et dont il est l\'auteur', function () {
        $this->withToken($this->membre->createToken('test')->plainTextToken)
            ->postJson(LIENS, versAdresse('0-w1-s1-v1:1', ['expire_le' => null]))
            ->assertCreated()
            ->assertJsonPath('expire_le', null);

        expect(LienCourt::query()->sole()->user_id)->toBe($this->membre->id);
    });

    test('règle 4 : un lien vers un livre entier', function () {
        $this->postJson(LIENS, versAdresse('1a-w2-s3-v4'))
            ->assertCreated()
            ->assertJsonPath('cible.adresse', '1a-w2-s3-v4')
            ->assertJsonPath('cible.niveau', 'livre');
    });

    test('un lien vers une collection publique, ou vers une des siennes', function () {
        $publique = Collection::factory()->publique()->create();
        $mienne = Collection::factory()->for($this->membre)->create();

        foreach ([$publique, $mienne] as $collection) {
            $this->actingAs($this->membre, 'sanctum')
                ->postJson(LIENS, ['cible' => ['type' => 'collection', 'id' => (string) $collection->id]])
                ->assertCreated()
                ->assertJsonPath('cible', ['type' => 'collection', 'id' => (string) $collection->id]);
        }
    });

    test('une collection privée, masquée ou inconnue : exactement la même réponse 404', function () {
        $privee = Collection::factory()->create();
        $masquee = Collection::factory()->publique()->create();
        $masquee->forceFill(['masque_le' => now()])->save();

        $reponses = array_map(
            fn (string $id) => $this->postJson(LIENS, ['cible' => ['type' => 'collection', 'id' => $id]])
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.champ', 'id')
                ->getContent(),
            [(string) $privee->id, (string) $masquee->id, '999', 'abc'],
        );

        expect(array_unique($reponses))->toHaveCount(1)
            ->and(LienCourt::query()->count())->toBe(0);
    });

    test('les champs manquants ou mal formés sont refusés', function (array $corps, array $champs) {
        $this->postJson(LIENS, $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', $champs);

        expect(LienCourt::query()->count())->toBe(0);
    })->with([
        'rien : une seule erreur, sur le parent' => [[], ['cible']],
        'cible qui n\'est pas un objet' => [['cible' => '0-w1-s1-v1:1'], ['cible']],
        'type inconnu' => [['cible' => ['type' => 'page', 'adresse' => '0-w1-s1-v1:1']], ['cible.type']],
        'adresse absente' => [['cible' => ['type' => 'adresse']], ['cible.adresse']],
        'id absent' => [['cible' => ['type' => 'collection']], ['cible.id']],
        'id en nombre' => [['cible' => ['type' => 'collection', 'id' => 1]], ['cible.id']],
        'date sans heure' => [versAdresse('0-w1-s1-v1:1', ['expire_le' => '2026-12-25']), ['expire_le']],
        'date impossible' => [versAdresse('0-w1-s1-v1:1', ['expire_le' => '2026-02-30T10:00:00Z']), ['expire_le']],
    ]);

    test('le passage : seulement avec une page, de l\'alphabet, et présent dans cette page', function (array $corps) {
        $collection = Collection::factory()->publique()->create();
        if ($corps['cible']['type'] === 'collection') {
            $corps['cible']['id'] = (string) $collection->id;
        }

        $this->postJson(LIENS, $corps)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', ['ERR_INVALID_PARAMETER'])
            ->assertJsonPath('erreurs.*.champ', ['passage']);

        expect(LienCourt::query()->count())->toBe(0);
    })->with([
        'avec une collection' => [['cible' => ['type' => 'collection'], 'passage' => 'abc']],
        'avec un livre' => [versAdresse('0-w1-s1-v1', ['passage' => 'abc'])],
        'hors alphabet' => [versAdresse('0-w1-s1-v1:1', ['passage' => 'Été'])],
        'vide' => [versAdresse('0-w1-s1-v1:1', ['passage' => ''])],
        'plus long qu\'une page' => [versAdresse('0-w1-s1-v1:1', ['passage' => str_repeat('a', 3201)])],
        'absent de la page' => [versAdresse('0-w1-s1-v1:1', ['passage' => str_repeat('ab', 20)])],
    ]);

    test('un passage fait d\'un seul espace est gardé : c\'est un symbole de l\'alphabet', function () {
        $this->postJson(LIENS, versAdresse('0-w1-s1-v1:1', ['passage' => ' ']))
            ->assertCreated()
            ->assertJsonPath('passage', ' ');
    });

    test('règle 11 : un visiteur choisit une date, jamais au-delà de 30 jours', function () {
        $this->freezeSecond(); // sans quoi la limite de 30 jours avance pendant le test

        $creer = fn (DateTimeInterface $date) => $this->postJson(LIENS, versAdresse('0-w1-s1-v1:1', ['expire_le' => $date->format(DATE_ATOM)]));

        $creer(now()->addDays(2))->assertCreated();
        expect(LienCourt::query()->sole()->expire_le?->equalTo(now()->addDays(2)))->toBeTrue();

        $creer(now()->addDays(30))->assertCreated();
        $creer(now()->addDays(30)->addSecond())
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['expire_le']);
    });

    test('un membre choisit la date qu\'il veut, dans n\'importe quel fuseau', function () {
        $this->actingAs($this->membre, 'sanctum')
            ->postJson(LIENS, versAdresse('0-w1-s1-v1:1', ['expire_le' => '2030-01-01T02:00:00+02:00']))
            ->assertCreated();

        // Gardée dans le fuseau de l'application (UTC) : c'est le même instant.
        expect(LienCourt::query()->sole()->expire_le?->toIso8601ZuluString())->toBe('2030-01-01T00:00:00Z');
    });

    test('une adresse invalide renvoie les erreurs de F5', function () {
        $this->postJson(LIENS, versAdresse('0-w9-s1-v1:1'))
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS')
            ->assertJsonPath('erreurs.0.champ', 'mur');
    });

    test('M13 : un lien vers la page d\'une autre bibliothèque ; inconnue : 404', function () {
        Bibliotheque::factory()->create(['identifiant' => 'babel-7']);
        $vers = fn (string $b) => ['cible' => ['type' => 'adresse', 'bibliotheque' => $b, 'adresse' => '0-w1-s1-v1:1']];

        $this->postJson(LIENS, $vers('babel-7'))->assertCreated()->assertJsonPath('cible.bibliotheque', 'babel-7');
        $this->postJson(LIENS, $vers('inconnue'))
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
    });

    test('A10 : 60 créations par minute par défaut, puis 429 avec Retry-After', function () {
        foreach (range(1, 60) as $i) {
            $this->postJson(LIENS, versAdresse("0-w1-s1-v1:{$i}"))->assertCreated();
        }

        $this->postJson(LIENS, versAdresse('0-w1-s1-v1:61'))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('erreurs.0.code', 'ERR_TOO_MANY_REQUESTS');
    });
});

describe('V12 : ouvrir un lien court', function () {
    test('une page : de quoi l\'afficher, sans l\'auteur ni le nombre de visites', function () {
        $lien = LienCourt::factory()->parUnMembre($this->membre)
            ->for(Adresse::enregistrer($this->ici, '1a-w2-s3-v4:5'))->create(['visites' => 0]);

        $this->getJson(LIENS."/{$lien->slug}")
            ->assertOk()
            ->assertExactJson([
                'slug' => $lien->slug,
                'cible' => [
                    'type' => 'adresse',
                    'bibliotheque' => $this->ici->identifiant,
                    'adresse' => '1a-w2-s3-v4:5',
                    'niveau' => 'page',
                    'adresse_a_ouvrir' => '1a-w2-s3-v4:5',
                ],
                'passage' => null,
                'expire_le' => null,
            ]);
        $this->getJson(LIENS."/{$lien->slug}")->assertOk();

        expect($lien->fresh()?->visites)->toBe(2); // une visite par ouverture
    });

    test('règle 4 : un livre s\'ouvre sur sa page 1', function () {
        $lien = LienCourt::factory()->for(Adresse::enregistrer($this->ici, '1a-w2-s3-v4'))->create();

        $this->getJson(LIENS."/{$lien->slug}")
            ->assertJsonPath('cible.niveau', 'livre')
            ->assertJsonPath('cible.adresse_a_ouvrir', '1a-w2-s3-v4:1');
    });

    test('une collection : renvoyée entière, sans les pages cachées ni son auteur', function () {
        $collection = Collection::factory()->for($this->membre)->publique()->create();
        $collection->pages()->attach(Adresse::enregistrer($this->ici, '0-w1-s1-v1:1')->id, ['position' => 1]);
        $cachee = Adresse::enregistrer($this->ici, '0-w1-s1-v1:2');
        $cachee->forceFill(['texte_banni_id' => TexteBanni::factory()->for($this->ici, 'origine')->create()->id])->save();
        $collection->pages()->attach($cachee->id, ['position' => 2]);
        $lien = LienCourt::factory()->versUneCollection($collection)->create();

        $reponse = $this->getJson(LIENS."/{$lien->slug}")
            ->assertOk()
            ->assertJsonPath('cible.type', 'collection')
            ->assertJsonPath('cible.collection.pages.*.adresse', ['0-w1-s1-v1:1']);

        expect($reponse->getContent())->not->toContain($this->membre->pseudo);
    });

    test('expiré : 410, et la visite ne compte pas', function () {
        $lien = LienCourt::factory()->create(['expire_le' => now()->subMinute(), 'visites' => 3]);

        $this->getJson(LIENS."/{$lien->slug}")
            ->assertStatus(410)
            ->assertJsonPath('erreurs.0.code', 'ERR_SHORT_LINK_EXPIRED')
            ->assertJsonPath('erreurs.0.champ', 'slug');

        expect($lien->fresh()?->visites)->toBe(3);
    });

    // Paramètre typé Closure : Pest passe la fonction telle quelle, on l'appelle dans le test (base prête).
    test('caché : 404 comme un lien inconnu, même s\'il est aussi expiré', function (Closure $preparer) {
        $lien = $preparer();
        $inconnu = $this->getJson(LIENS.'/abcdefgh')->assertNotFound()->getContent();

        expect($this->getJson(LIENS."/{$lien->slug}")->assertNotFound()->getContent())->toBe($inconnu);

        $lien->forceFill(['expire_le' => now()->subDay()])->save();
        expect($this->getJson(LIENS."/{$lien->slug}")->assertNotFound()->getContent())->toBe($inconnu)
            ->and(json_decode($inconnu)->erreurs[0]->champ)->toBe('slug');
    })->with([
        'le lien lui-même (règle 14)' => fn () => LienCourt::factory()->create(['masque_le' => now()]),
        'sa page contient un texte banni (règle 18)' => fn () => LienCourt::factory()
            ->for(Adresse::factory()->state(['texte_banni_id' => TexteBanni::factory()]))->create(),
        'sa collection est masquée' => fn () => LienCourt::factory()
            ->versUneCollection(Collection::factory()->publique()->create(['masque_le' => now()]))->create(),
        'sa collection est redevenue privée' => fn () => LienCourt::factory()
            ->versUneCollection(Collection::factory()->create())->create(),
    ]);

    test('« ne s\'ouvre pas pour les autres » : son auteur ouvre encore le lien si sa cible est cachée', function () {
        $banni = TexteBanni::factory()->for($this->ici, 'origine')->create();
        $versPage = LienCourt::factory()->parUnMembre($this->membre)
            ->for(Adresse::factory()->for($this->ici)->state(['texte_banni_id' => $banni->id]))->create();
        $versMaCollection = LienCourt::factory()->parUnMembre($this->membre)
            ->versUneCollection(Collection::factory()->for($this->membre)->create())->create();

        foreach ([$versPage, $versMaCollection] as $lien) {
            $this->getJson(LIENS."/{$lien->slug}")->assertNotFound();
            $this->actingAs($this->membre, 'sanctum')->getJson(LIENS."/{$lien->slug}")->assertOk();
            app('auth')->forgetGuards(); // le tour suivant commence sans membre connecté
        }
    });

    test('mais pas si un administrateur a masqué le lien, ni si c\'est la collection privée d\'un autre', function () {
        $masque = LienCourt::factory()->parUnMembre($this->membre)->create(['masque_le' => now()]);
        // Publique quand le lien a été créé, privée depuis : le lien ne donne aucun droit sur elle.
        $autrui = LienCourt::factory()->parUnMembre($this->membre)
            ->versUneCollection(Collection::factory()->create())->create();

        foreach ([$masque, $autrui] as $lien) {
            $this->actingAs($this->membre, 'sanctum')->getJson(LIENS."/{$lien->slug}")->assertNotFound();
        }
    });
});

describe('mes liens courts', function () {
    test('seulement les miens, du plus récent au plus ancien, avec leurs visites', function () {
        $ancien = LienCourt::factory()->parUnMembre($this->membre)->create(['visites' => 4, 'created_at' => now()->subDay()]);
        $recent = LienCourt::factory()->parUnMembre($this->membre)
            ->versUneCollection(Collection::factory()->publique()->create())->create();
        LienCourt::factory()->create(); // celui d'un visiteur

        $this->actingAs($this->membre, 'sanctum')->getJson('/api/v1/app/moi/liens-courts')
            ->assertOk()
            ->assertJsonPath('elements.*.slug', [$recent->slug, $ancien->slug])
            ->assertJsonPath('elements.1.visites', 4);
    });

    test('supprimer le sien : 204 ; celui d\'un autre ou d\'un visiteur : 404', function () {
        $mien = LienCourt::factory()->parUnMembre($this->membre)->create();
        $autres = [LienCourt::factory()->parUnMembre()->create(), LienCourt::factory()->create()];

        $this->actingAs($this->membre, 'sanctum')->deleteJson("/api/v1/app/moi/liens-courts/{$mien->slug}")->assertNoContent();
        foreach ($autres as $autre) {
            $this->actingAs($this->membre, 'sanctum')->deleteJson("/api/v1/app/moi/liens-courts/{$autre->slug}")
                ->assertNotFound()
                ->assertJsonPath('erreurs.0.champ', 'slug');
        }

        expect(LienCourt::query()->count())->toBe(2);
    });
});
