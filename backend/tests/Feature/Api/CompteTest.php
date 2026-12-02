<?php

/*
 * Issue #17 (M9, M10, règle 19) : modifier son pseudo, son email ou son mot de passe ; supprimer son compte.
 *
 * Avec un vrai jeton et pas actingAs() : changer de mot de passe révoque tous les jetons SAUF celui de
 * l'appel, il en faut donc un vrai.
 */

use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

const MOI = '/api/v1/app/moi';

beforeEach(function () {
    Bibliotheque::factory()->locale()->create();
    $this->membre = User::factory()->create(['pseudo' => 'lectrice', 'email' => 'lectrice@example.com']);
    $this->withToken($this->membre->createToken('appel')->plainTextToken);
});

describe('M9 : modifier son compte', function () {
    test('changer de pseudo ne demande pas le mot de passe, et ne touche pas au reste', function () {
        $this->patchJson(MOI, ['pseudo' => 'liseuse'])
            ->assertOk()
            ->assertJsonPath('pseudo', 'liseuse')
            ->assertJsonPath('email', 'lectrice@example.com');
    });

    test('changer d\'email demande le mot de passe actuel : absent 422, faux 401', function () {
        $this->patchJson(MOI, ['email' => 'autre@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['mot_de_passe_actuel']);
        $this->patchJson(MOI, ['email' => 'autre@example.com', 'mot_de_passe_actuel' => 'faux'])
            ->assertUnauthorized()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS')
            ->assertJsonPath('erreurs.0.champ', 'mot_de_passe_actuel');
        expect($this->membre->fresh()?->email)->toBe('lectrice@example.com');

        $this->patchJson(MOI, ['email' => 'Autre@Example.com', 'mot_de_passe_actuel' => 'password'])
            ->assertOk()
            ->assertJsonPath('email', 'autre@example.com');
    });

    test('renvoyer son propre email n\'est pas en changer : pas de mot de passe demandé', function () {
        $this->patchJson(MOI, ['pseudo' => 'lectrice', 'email' => 'Lectrice@example.com'])->assertOk();
    });

    test('pseudo ou email déjà pris : 409', function () {
        User::factory()->create(['pseudo' => 'pris', 'email' => 'pris@example.com']);

        $this->patchJson(MOI, ['pseudo' => 'pris', 'email' => 'PRIS@example.com', 'mot_de_passe_actuel' => 'password'])
            ->assertConflict()
            ->assertJsonPath('erreurs.*.champ', ['pseudo', 'email']);
    });

    test('mauvais mot de passe : on n\'apprend pas si l\'email visé a un compte', function () {
        User::factory()->create(['email' => 'pris@example.com']);

        $this->patchJson(MOI, ['email' => 'pris@example.com', 'mot_de_passe_actuel' => 'faux'])->assertUnauthorized();
    });

    test('aucun champ modifiable, ou un champ qu\'on ne peut pas changer : 422, et toujours membre', function (array $corps) {
        $this->patchJson(MOI, $corps)->assertUnprocessable();

        expect($this->membre->fresh()?->isAdmin())->toBeFalse()
            ->and($this->membre->fresh()?->pseudo)->toBe('lectrice');
    })->with([
        'rien' => [[]],
        'role' => [['role' => 'admin']],
        'pseudo vide' => [['pseudo' => '']],
        'pseudo null' => [['pseudo' => null]],
        'mot de passe trop court' => [['mot_de_passe' => '1234567', 'mot_de_passe_actuel' => 'password']],
    ]);

    test('role ajouté à un champ permis est ignoré', function () {
        $this->patchJson(MOI, ['pseudo' => 'liseuse', 'role' => 'admin'])->assertOk()->assertJsonPath('role', 'membre');

        expect($this->membre->fresh()?->isAdmin())->toBeFalse();
    });

    test('changer de mot de passe coupe les autres accès, pas celui de l\'appel', function () {
        $autre = $this->membre->createToken('autre appareil');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->membre->id, 'payload' => '', 'last_activity' => time()]);

        $this->patchJson(MOI, ['mot_de_passe' => 'nouveau-mdp', 'mot_de_passe_actuel' => 'faux'])->assertUnauthorized();
        expect($this->membre->tokens()->count())->toBe(2);

        $this->patchJson(MOI, ['mot_de_passe' => 'nouveau-mdp', 'mot_de_passe_actuel' => 'password'])->assertOk();

        expect(Hash::check('nouveau-mdp', (string) $this->membre->fresh()?->password))->toBeTrue()
            ->and($this->membre->tokens()->whereKey($autre->accessToken->id)->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $this->membre->id)->exists())->toBeFalse();

        app('auth')->forgetGuards(); // relire vraiment le jeton de l'appel dans la base
        $this->getJson(MOI)->assertOk();
    });

    test('un compte GitHub sans mot de passe en choisit un sans ancien à donner', function () {
        $github = User::factory()->create(['password' => null]);

        $this->withToken($github->createToken('appel')->plainTextToken)
            ->patchJson(MOI, ['mot_de_passe' => 'nouveau-mdp'])
            ->assertOk();

        expect(Hash::check('nouveau-mdp', (string) $github->fresh()?->password))->toBeTrue();
    });
});

describe('M10 : supprimer son compte', function () {
    test('mot de passe absent 422, faux 401 : rien n\'est supprimé', function () {
        $this->deleteJson(MOI)->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['mot_de_passe']);
        $this->deleteJson(MOI, ['mot_de_passe' => 'faux'])
            ->assertUnauthorized()
            ->assertJsonPath('erreurs.0.champ', 'mot_de_passe');

        expect($this->membre->fresh())->not->toBeNull();
    });

    test('204 : tout est effacé, jetons compris, sauf les signalements, gardés sans auteur (règle 19)', function () {
        MarquePage::factory()->for($this->membre)->create();
        Annotation::factory()->for($this->membre)->create();
        $signalement = Signalement::factory()->for(Annotation::factory()->publique())->create();
        $signalement->auteur()->associate($this->membre)->save();

        $this->deleteJson(MOI, ['mot_de_passe' => 'password'])->assertNoContent();

        expect(User::query()->find($this->membre->id))->toBeNull()
            ->and(MarquePage::query()->count())->toBe(0)
            ->and(Annotation::query()->where('user_id', $this->membre->id)->count())->toBe(0)
            ->and(DB::table('personal_access_tokens')->count())->toBe(0)
            ->and($signalement->fresh())->not->toBeNull()
            ->and($signalement->fresh()?->auteur_id)->toBeNull();
    });

    test('un compte GitHub sans mot de passe confirme en retapant son pseudo', function () {
        $github = User::factory()->create(['pseudo' => 'octo', 'password' => null]);
        $this->withToken($github->createToken('appel')->plainTextToken);

        $this->deleteJson(MOI, ['pseudo' => 'autre'])->assertUnprocessable()->assertJsonPath('erreurs.*.champ', ['pseudo']);
        $this->deleteJson(MOI, ['pseudo' => 'octo'])->assertNoContent();
    });
});
