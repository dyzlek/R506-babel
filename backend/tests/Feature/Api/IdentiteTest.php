<?php

use Babel\Moteur\Moteur;

// B6 : connaître notre identité. GET /api/v1/identite
// La plateforme et les autres bibliothèques la lisent ; l'empreinte leur montre si notre clé a changé (A9).
// Référence : docs/contrat/openapi.yaml, et docs/cahier-des-charges.md, livrable 1 (B6) et livrable 2 (F8).

it('donne exactement les champs du contrat', function () {
    config([
        'bibliotheque.identifiant' => 'babel-test',
        'bibliotheque.nom' => 'Bibliothèque de Babel',
        'bibliotheque.description' => 'Toutes les pages possibles.',
        'bibliotheque.application_web' => 'https://babel.example.com',
    ]);

    $this->getJson('/api/v1/identite')
        ->assertOk()
        ->assertExactJson([
            'identifiant' => 'babel-test',
            'nom' => 'Bibliothèque de Babel',
            'description' => 'Toutes les pages possibles.',
            'empreinte_cle' => app(Moteur::class)->empreinte(),
            'algorithme' => 'babel-moteur/v1',
            'contrat' => '1.1.0',
            'application_web' => 'https://babel.example.com',
        ]);
});

it('sans description : un texte vide ; sans application web en ligne : null', function () {
    config(['bibliotheque.description' => null, 'bibliotheque.application_web' => null]);

    $this->getJson('/api/v1/identite')
        ->assertOk()
        ->assertJsonPath('description', '')
        ->assertJsonPath('application_web', null);
});

it('ne laisse jamais sortir la clé du moteur', function () {
    $cle = config('babel.cle');
    $contenu = $this->getJson('/api/v1/identite')->getContent();

    expect($cle)->toBeString()->not->toBe('')
        ->and($contenu)->not->toContain($cle)
        ->and($contenu)->not->toContain(str_replace('base64:', '', $cle))
        ->and($contenu)->not->toContain('base64:');
});

it('change d\'empreinte quand la clé change : c\'est ce qui la rend utile au réseau', function () {
    $avant = $this->getJson('/api/v1/identite')->json('empreinte_cle');

    config(['babel.cle' => 'base64:'.base64_encode(random_bytes(32))]);
    app()->forgetInstance(Moteur::class);

    expect($this->getJson('/api/v1/identite')->json('empreinte_cle'))->not->toBe($avant);
});

it('porte le nom de route api.identite', function () {
    expect(route('api.identite', absolute: false))->toBe('/api/v1/identite');
});
