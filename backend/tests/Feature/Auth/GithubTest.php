<?php

use App\Auth\CodesDeConnexion;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as ProfilGithub;

/**
 * Connexion avec GitHub (issue #4). On ne parle jamais à GitHub dans les tests : Socialite::fake()
 * remplace le profil renvoyé au retour.
 */
function profilGithub(string $id = '4242', ?string $email = 'ada@example.com', string $pseudo = 'ada'): ProfilGithub
{
    return (new ProfilGithub)->map(['id' => $id, 'nickname' => $pseudo, 'name' => 'Ada', 'email' => $email]);
}

beforeEach(function () {
    config(['app.frontend_url' => 'http://localhost:4200']);
});

/** Le code à usage unique du retour de GitHub, lu dans le fragment de l'adresse du front. */
function codeDuRetour(TestResponse $reponse): string
{
    $adresse = (string) $reponse->headers->get('Location');
    expect($adresse)->toStartWith('http://localhost:4200/connexion/github#code=');

    return substr($adresse, strpos($adresse, '#code=') + strlen('#code='));
}

it('envoie le navigateur chez GitHub', function () {
    Socialite::fake('github');

    $this->get('/auth/github/redirect')->assertRedirect();
});

it('crée un membre au premier retour, et le front échange le code contre un jeton', function () {
    Socialite::fake('github', profilGithub());

    $code = codeDuRetour($this->get('/auth/github/callback'));

    $user = User::query()->where('github_id', '4242')->sole();
    expect($user->pseudo)->toBe('ada')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->password)->toBeNull()
        ->and(strlen($code))->toBe(CodesDeConnexion::LONGUEUR);
    $this->assertGuest('web'); // pas de session : l'API ne connaît que les jetons

    $jeton = $this->postJson('/api/v1/app/auth/github', ['code' => $code])
        ->assertOk()
        ->assertJsonPath('utilisateur.pseudo', 'ada')
        ->json('jeton');

    expect($user->fresh()->derniere_connexion_le)->not->toBeNull();
    app('auth')->forgetGuards();
    $this->withToken($jeton)->getJson('/api/v1/app/moi')->assertOk()->assertJsonPath('pseudo', 'ada');
});

it("le code ne sert qu'une fois, et expire au bout de 60 secondes", function () {
    Socialite::fake('github', profilGithub());
    $code = codeDuRetour($this->get('/auth/github/callback'));

    $this->postJson('/api/v1/app/auth/github', ['code' => $code])->assertOk();
    $this->postJson('/api/v1/app/auth/github', ['code' => $code])
        ->assertUnauthorized()
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS');

    $autre = codeDuRetour($this->get('/auth/github/callback'));
    $this->travel(CodesDeConnexion::DUREE_SECONDES + 1)->seconds();
    $this->postJson('/api/v1/app/auth/github', ['code' => $autre])->assertUnauthorized();
});

it('refuse un code inventé ou mal formé', function () {
    $this->postJson('/api/v1/app/auth/github', ['code' => str_repeat('a', CodesDeConnexion::LONGUEUR)])
        ->assertUnauthorized();
    $this->postJson('/api/v1/app/auth/github', ['code' => 'court'])->assertUnprocessable();
});

it("refuse l'échange si le compte a été suspendu entre-temps", function () {
    Socialite::fake('github', profilGithub());
    $code = codeDuRetour($this->get('/auth/github/callback'));
    User::query()->where('github_id', '4242')->sole()->forceFill(['suspendu_le' => now()])->save();

    $this->postJson('/api/v1/app/auth/github', ['code' => $code])
        ->assertForbidden()
        ->assertJsonPath('erreurs.0.code', 'ERR_ACCOUNT_SUSPENDED');
});

it('retrouve le membre par son identifiant GitHub, même si son email a changé', function () {
    $user = User::factory()->create();
    $user->forceFill(['github_id' => '4242'])->save();
    Socialite::fake('github', profilGithub(email: 'nouvel-email@example.com'));

    $code = codeDuRetour($this->get('/auth/github/callback'));

    $this->postJson('/api/v1/app/auth/github', ['code' => $code])->assertOk()->assertJsonPath('utilisateur.id', (string) $user->id);
    expect(User::count())->toBe(1);
});

it('ne relie pas un compte existant par son email', function () {
    User::factory()->create(['email' => 'ada@example.com']);
    Socialite::fake('github', profilGithub());

    $this->get('/auth/github/callback')
        ->assertRedirect('http://localhost:4200/connexion?erreur=ERR_OAUTH_EMAIL_TAKEN');

    $this->assertGuest('web');
    expect(User::query()->whereNotNull('github_id')->exists())->toBeFalse();
});

it('refuse un profil GitHub sans email', function () {
    Socialite::fake('github', profilGithub(email: null));

    $this->get('/auth/github/callback')
        ->assertRedirect('http://localhost:4200/connexion?erreur=ERR_OAUTH_NO_EMAIL');
    $this->assertGuest('web');
});

it('refuse un nouveau compte quand les inscriptions sont fermées', function () {
    Reglage::query()->create(['cle' => Reglage::INSCRIPTIONS_OUVERTES, 'valeur' => '0']);
    Socialite::fake('github', profilGithub());

    $this->get('/auth/github/callback')
        ->assertRedirect('http://localhost:4200/connexion?erreur=ERR_REGISTRATION_CLOSED');
    expect(User::count())->toBe(0);
});

it('refuse un compte suspendu', function () {
    $user = User::factory()->create();
    $user->forceFill(['github_id' => '4242', 'suspendu_le' => now()])->save();
    Socialite::fake('github', profilGithub());

    $this->get('/auth/github/callback')
        ->assertRedirect('http://localhost:4200/connexion?erreur=ERR_ACCOUNT_SUSPENDED');
    $this->assertGuest('web');
});

it('prend un autre pseudo si celui de GitHub est déjà pris', function () {
    User::factory()->create(['pseudo' => 'ada']);
    Socialite::fake('github', profilGithub());

    $this->get('/auth/github/callback');

    expect(User::query()->where('github_id', '4242')->sole()->pseudo)->toStartWith('ada-');
});

it('raccourcit un pseudo GitHub (39 caractères au plus) aux 30 du contrat, même déjà pris', function () {
    $long = str_repeat('a', 39);
    User::factory()->create(['pseudo' => str_repeat('a', 30)]);
    Socialite::fake('github', profilGithub(pseudo: $long));

    $this->get('/auth/github/callback');

    expect(User::query()->where('github_id', '4242')->sole()->pseudo)
        ->toStartWith(str_repeat('a', 24).'-')
        ->and(mb_strlen(User::query()->where('github_id', '4242')->sole()->pseudo))->toBeLessThanOrEqual(30);
});

it('refuse un retour dont le state ne correspond pas', function () {
    $faux = Mockery::mock(GithubProvider::class);
    $faux->shouldReceive('user')->andThrow(new InvalidStateException);
    Socialite::shouldReceive('driver')->with('github')->andReturn($faux);

    $this->get('/auth/github/callback')
        ->assertRedirect('http://localhost:4200/connexion?erreur=ERR_OAUTH_STATE');
    $this->assertGuest('web');
});

it("ne laisse pas un membre GitHub se connecter par mot de passe (il n'en a pas)", function () {
    $user = User::factory()->create(['email' => 'ada@example.com', 'password' => null]);
    $user->forceFill(['github_id' => '4242'])->save();

    $this->postJson('/api/v1/app/auth/connexion', ['email' => 'ada@example.com', 'mot_de_passe' => 'nimporte'])
        ->assertUnauthorized()
        ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_CREDENTIALS');
});
