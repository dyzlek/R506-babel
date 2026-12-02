<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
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
