<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Pest : l'outil de test. Un test s'écrit test('ce qu'on vérifie', function () { … }) ; « php artisan test »
| les lance tous. Ce fichier est lu avant les tests.
|
| Les tests du dossier Feature héritent de Tests\TestCase (requêtes HTTP simulées, garde-fous) et de
| RefreshDatabase : chaque test part d'une base vide (une base SQLite en mémoire, voir phpunit.xml), et ce
| qu'il écrit est effacé ensuite. Les tests Unit, eux, n'ont pas besoin de Laravel ni de base.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| expect($valeur)->toBe(…) vérifie une valeur. On peut y ajouter ses propres vérifications : celle-ci, laissée
| par le modèle de projet de Laravel, n'est pas utilisée.
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
| Une fonction d'aide commune à tous les tests se déclarerait ici. Celle-ci, laissée par le modèle de
| projet, est vide et n'est pas utilisée.
*/

function something()
{
    // ..
}
