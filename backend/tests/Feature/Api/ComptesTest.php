<?php

/*
 * Issue #16 (V19, M1) : s'inscrire, se connecter et se déconnecter, avec un jeton Sanctum (contrat commun).
 */

use App\Enums\Role;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

const INSCRIPTION = '/api/v1/app/auth/inscription';
const CONNEXION = '/api/v1/app/auth/connexion';

/** Le corps d'une inscription valide. */
function inscription(array $avec = []): array
{
    return ['pseudo' => 'borges', 'email' => 'borges@example.com', 'mot_de_passe' => 'un mot de passe', ...$avec];
}

describe('V19 : inscription', function () {
    test('201 : un membre, mot de passe haché, et un jeton qui marche tout de suite', function () {
        $reponse = $this->postJson(INSCRIPTION, inscription(['email' => 'Borges@Example.com']))
            ->assertCreated()
            ->assertJsonPath('type', 'Bearer')
            ->assertJsonPath('utilisateur.pseudo', 'borges')
            ->assertJsonPath('utilisateur.role', 'membre');

        $membre = User::query()->sole();
        expect($membre->email)->toBe('borges@example.com') // rangé en minuscules : la connexion le retrouve
            ->and($membre->role)->toBe(Role::Membre)
            ->and(Hash::check('un mot de passe', (string) $membre->password))->toBeTrue()
            ->and($membre->derniere_connexion_le)->not->toBeNull()
            ->and($reponse->getContent())->not->toContain((string) $membre->password);

        $this->withToken($reponse->json('jeton'))->getJson('/api/v1/app/moi')
            ->assertOk()
            ->assertJsonPath('id', (string) $membre->id);
    });

    test('le jeton en clair n\'est pas dans la base, seulement son empreinte', function () {
        $jeton = $this->postJson(INSCRIPTION, inscription())->json('jeton');

        [$id, $secret] = explode('|', $jeton, 2);
        expect(PersonalAccessToken::query()->findOrFail($id)->token)->toBe(hash('sha256', $secret));
    });

    test('pseudo et email déjà pris : 409, une erreur par champ', function () {
        User::factory()->create(['pseudo' => 'borges', 'email' => 'borges@example.com']);

        $this->postJson(INSCRIPTION, inscription(['email' => 'BORGES@example.com']))
            ->assertConflict()
            ->assertJsonPath('erreurs.*.code', ['ERR_ALREADY_EXISTS', 'ERR_ALREADY_EXISTS'])
            ->assertJsonPath('erreurs.*.champ', ['pseudo', 'email']);
        $this->postJson(INSCRIPTION, inscription(['email' => 'autre@example.com']))
            ->assertConflict()
            ->assertJsonPath('erreurs.*.champ', ['pseudo']);

        expect(User::query()->count())->toBe(1);
    });

    test('les limites du contrat : pseudo de 30 caractères, mot de passe de 8 au moins', function () {
        $this->postJson(INSCRIPTION, inscription(['pseudo' => str_repeat('é', 31), 'email' => 'pas un email', 'mot_de_passe' => '1234567']))
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.code', array_fill(0, 3, 'ERR_INVALID_PARAMETER'))
            ->assertJsonPath('erreurs.*.champ', ['pseudo', 'email', 'mot_de_passe']);

        $this->postJson(INSCRIPTION, inscription(['pseudo' => str_repeat('é', 30), 'mot_de_passe' => '12345678']))->assertCreated();
    });

    test('le mot de passe est pris tel quel, espaces du bord compris', function () {
        $this->postJson(INSCRIPTION, inscription(['mot_de_passe' => '  secret  ']))->assertCreated();

        $this->postJson(CONNEXION, ['email' => 'borges@example.com', 'mot_de_passe' => 'secret'])->assertUnauthorized();
        $this->postJson(CONNEXION, ['email' => 'borges@example.com', 'mot_de_passe' => '  secret  '])->assertOk();
    });

    test('on ne devient pas administrateur en ajoutant role à la requête', function () {
        $this->postJson(INSCRIPTION, inscription(['role' => 'admin']))->assertCreated();

        expect(User::query()->sole()->isAdmin())->toBeFalse();
    });

    test('A8 : inscriptions fermées, 403 avant même de regarder le formulaire', function () {
        Reglage::ecrire(Reglage::INSCRIPTIONS_OUVERTES, '0');

        foreach ([inscription(), []] as $corps) {
            $this->postJson(INSCRIPTION, $corps)
                ->assertForbidden()
                ->assertJsonPath('erreurs.0.code', 'ERR_REGISTRATION_CLOSED')
                ->assertJsonPath('erreurs.0.champ', null);
        }

        expect(User::query()->count())->toBe(0);
    });
});

describe('M1 : connexion', function () {
    test('un nouveau jeton à chaque fois, et la date de connexion est notée (A1)', function () {
        $membre = User::factory()->create(['email' => 'borges@example.com', 'updated_at' => now()->subDay()]);
        $connecter = fn () => $this->postJson(CONNEXION, ['email' => 'Borges@example.com', 'mot_de_passe' => 'password'])
            ->assertOk()
            ->assertJsonPath('utilisateur.id', (string) $membre->id)
            ->json('jeton');

        expect($connecter())->not->toBe($connecter());

        $membre->refresh();
        expect($membre->tokens()->count())->toBe(2) // deux appareils, deux jetons
            ->and($membre->derniere_connexion_le)->not->toBeNull()
            ->and($membre->updated_at?->isToday())->toBeFalse(); // se connecter ne modifie pas le profil
    });

    test('email inconnu, mot de passe faux ou compte GitHub sans mot de passe : exactement le même 401', function () {
        User::factory()->create(['email' => 'connu@example.com']);
        User::factory()->create(['email' => 'github@example.com', 'password' => null]);

        $reponses = array_map(
            fn (array $corps) => $this->postJson(CONNEXION, $corps)
                ->assertUnauthorized()
                ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS')
                ->assertJsonPath('erreurs.0.champ', null)
                ->getContent(),
            [
                ['email' => 'inconnu@example.com', 'mot_de_passe' => 'password'],
                ['email' => 'pas un email', 'mot_de_passe' => 'password'],
                ['email' => 'connu@example.com', 'mot_de_passe' => 'faux'],
                ['email' => 'github@example.com', 'mot_de_passe' => 'password'],
            ],
        );

        expect(array_unique($reponses))->toHaveCount(1);
    });

    test('A2 : un compte suspendu le sait seulement avec le bon mot de passe', function () {
        $membre = User::factory()->create();
        $membre->suspendre();

        $this->postJson(CONNEXION, ['email' => $membre->email, 'mot_de_passe' => 'faux'])->assertUnauthorized();
        $this->postJson(CONNEXION, ['email' => $membre->email, 'mot_de_passe' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('erreurs.0.code', 'ERR_ACCOUNT_SUSPENDED');

        expect($membre->tokens()->count())->toBe(0);
    });

    test('un champ absent ou d\'un autre type : 422, pas une erreur 500', function () {
        $this->postJson(CONNEXION, ['email' => ['a'], 'mot_de_passe' => 12])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.*.champ', ['email', 'mot_de_passe']);
        $this->postJson(CONNEXION, [])->assertUnprocessable();
    });

    test('au-delà de 5 essais par minute sur un email : 429, mais un autre email peut encore essayer', function () {
        $essayer = fn (string $email) => $this->postJson(CONNEXION, ['email' => $email, 'mot_de_passe' => 'faux']);

        foreach (range(1, 5) as $essai) {
            $essayer('x@example.com')->assertUnauthorized();
        }

        $essayer('X@example.com') // la casse ne remet pas le compteur à zéro
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('erreurs.0.code', 'ERR_TOO_MANY_REQUESTS');
        $essayer('y@example.com')->assertUnauthorized();
    });

    test('changer d\'email à chaque essai ne contourne pas la limite : 30 par minute et par adresse IP', function () {
        foreach (range(1, 30) as $i) {
            $this->postJson(CONNEXION, ['email' => "x{$i}@example.com", 'mot_de_passe' => 'faux'])->assertUnauthorized();
        }

        $this->postJson(CONNEXION, ['email' => 'x31@example.com', 'mot_de_passe' => 'faux'])->assertTooManyRequests();
    });
});

describe('qui suis-je, et déconnexion', function () {
    test('GET /app/moi : mon profil, sans mot de passe ni secrets', function () {
        $membre = User::factory()->create(['pseudo' => 'borges']);

        $this->withToken($membre->createToken('test')->plainTextToken)->getJson('/api/v1/app/moi')
            ->assertOk()
            ->assertExactJson([
                'id' => (string) $membre->id,
                'pseudo' => 'borges',
                'email' => $membre->email,
                'role' => 'membre',
                'cree_le' => $membre->created_at?->toIso8601String(),
            ]);
    });

    test('déconnexion : seul le jeton de cet appel est révoqué', function () {
        $membre = User::factory()->create();
        $telephone = $membre->createToken('téléphone')->plainTextToken;
        $ordinateur = $membre->createToken('ordinateur')->plainTextToken;

        $this->withToken($telephone)->postJson('/api/v1/app/auth/deconnexion')->assertNoContent();

        // Dans un test, Laravel garde le membre en mémoire d'une requête à l'autre : on l'oublie, pour que
        // chaque jeton soit vraiment relu dans la base.
        app('auth')->forgetGuards();
        $this->withToken($telephone)->getJson('/api/v1/app/moi')->assertUnauthorized();
        app('auth')->forgetGuards();
        $this->withToken($ordinateur)->getJson('/api/v1/app/moi')->assertOk();
    });

    test('un jeton inventé, ou aucun : 401', function (?string $jeton) {
        $requete = $jeton === null ? $this : $this->withToken($jeton);

        $requete->getJson('/api/v1/app/moi')
            ->assertUnauthorized()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNAUTHENTICATED');
    })->with(['aucun' => null, 'inventé' => '1|abcdef', 'sans numéro' => 'abcdef']);

    test('une session du site (cookie) n\'ouvre pas l\'API : seul le jeton compte', function () {
        $this->actingAs(User::factory()->create(), 'web');

        $this->getJson('/api/v1/app/moi', ['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])
            ->assertUnauthorized();
    });
});
