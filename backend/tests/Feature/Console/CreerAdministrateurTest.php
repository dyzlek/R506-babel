<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('crée un administrateur, mot de passe demandé deux fois et haché', function () {
    $this->artisan('babel:admin', ['email' => 'Chef@Example.com', '--pseudo' => 'chef'])
        ->expectsQuestion('Mot de passe (8 caractères au moins)', 'un-long-secret')
        ->expectsQuestion('Le même, une seconde fois', 'un-long-secret')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'chef@example.com')->sole();
    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->pseudo)->toBe('chef')
        ->and(Hash::check('un-long-secret', $admin->password))->toBeTrue();
});

it('promeut un compte existant sans toucher à son mot de passe', function () {
    $membre = User::factory()->create(['email' => 'membre@example.com']);
    $hache = $membre->password;

    $this->artisan('babel:admin', ['email' => 'membre@example.com'])->assertSuccessful();

    expect($membre->refresh()->isAdmin())->toBeTrue()
        ->and($membre->password)->toBe($hache);
});

it('ne crée rien si les deux mots de passe diffèrent', function () {
    $this->artisan('babel:admin', ['email' => 'chef@example.com'])
        ->expectsQuestion('Mot de passe (8 caractères au moins)', 'un-long-secret')
        ->expectsQuestion('Le même, une seconde fois', 'un-autre-secret')
        ->assertFailed();

    expect(User::query()->where('email', 'chef@example.com')->exists())->toBeFalse();
});

it("applique les règles de l'inscription : mot de passe trop court, pseudo déjà pris", function () {
    User::factory()->create(['pseudo' => 'chef']);

    $this->artisan('babel:admin', ['email' => 'chef@example.com', '--pseudo' => 'chef'])
        ->expectsQuestion('Mot de passe (8 caractères au moins)', 'court')
        ->expectsQuestion('Le même, une seconde fois', 'court')
        ->assertFailed();

    expect(User::query()->where('email', 'chef@example.com')->exists())->toBeFalse();
});
