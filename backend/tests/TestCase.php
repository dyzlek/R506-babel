<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

/**
 * La base de tous les tests (tests/Pest.php la donne aux tests Feature). Deux garde-fous pour toute la suite :
 * aucun appel réseau réel, et chaque réponse de l'API comparée au contrat commun.
 */
abstract class TestCase extends BaseTestCase
{
    // setUp() : lancée avant chaque test. parent::setUp() démarre d'abord l'application Laravel.
    protected function setUp(): void
    {
        parent::setUp();

        // Aucun test n'appelle internet : un pair, l'annuaire, tout se simule avec Http::fake(). Un appel oublié
        // échoue au lieu de partir vers une vraie adresse (et de rendre le test lent ou dépendant du réseau).
        Http::preventStrayRequests();
    }

    /**
     * Toutes les requêtes des tests passent par ici (get, postJson, json…) : chaque réponse de l'API est donc
     * comparée au contrat commun, en plus de ce que le test vérifie. Voir Tests\ContratApi.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $reponse = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        ContratApi::lire()->verifier($method, (string) $uri, $reponse);

        return $reponse;
    }
}
