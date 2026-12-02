<?php

/*
 * La page d'accueil du serveur (remplace celle du starter kit) : elle dit quelle bibliothèque répond et où aller.
 */

use Babel\Moteur\Moteur;

it('présente la bibliothèque et son empreinte, jamais la clé', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(config('bibliotheque.nom'))
        ->assertSee(app(Moteur::class)->empreinte())
        ->assertSee('/api/v1/identite')
        ->assertDontSee((string) config('babel.cle'));
});
