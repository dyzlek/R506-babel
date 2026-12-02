<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les pages Blade demandent le manifeste de Vite, qui n'existe qu'après « npm run build ».
        // Les tests n'ont besoin ni du CSS ni du JavaScript : ils passent sans construire le front.
        $this->withoutVite();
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

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
