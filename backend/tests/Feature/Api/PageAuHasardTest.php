<?php

use App\Babel\Validateur;
use App\Models\Bibliotheque;

// V9 : ouvrir une page au hasard. GET /api/v1/app/hasard donne une adresse ; l'application web lit ensuite
// la page comme n'importe quelle autre.

it('tire l\'adresse d\'une de nos pages, sans son texte', function () {
    $reponse = $this->getJson('/api/v1/app/hasard')
        ->assertOk()
        ->assertExactJsonStructure(['bibliotheque', 'adresse'])
        ->assertJsonPath('bibliotheque', Bibliotheque::locale()->identifiant);

    expect(app(Validateur::class)->validerPage($reponse->json('adresse'))->valide)->toBeTrue();
    $this->getJson('/api/v1/app/pages/'.$reponse->json('adresse'))->assertOk();
});

it('tire une autre page à chaque appel et interdit la mise en cache', function () {
    $premiere = $this->getJson('/api/v1/app/hasard');

    expect($premiere->headers->get('Cache-Control'))->toContain('no-store')
        ->and($this->getJson('/api/v1/app/hasard')->json('adresse'))->not->toBe($premiere->json('adresse'));
});

it('porte le nom de route api.app.hasard', function () {
    expect(route('api.app.hasard', absolute: false))->toBe('/api/v1/app/hasard');
});
