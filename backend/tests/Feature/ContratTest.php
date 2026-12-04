<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use Tests\ContratApi;

/*
| Le contrat d'API commun, vu dans son ensemble. Le détail de chaque réponse est vérifié dans tous les autres
| tests, automatiquement : voir TestCase::call() et Tests\ContratApi.
*/

/** Les routes du contrat pas encore écrites. Cette liste ne peut que raccourcir : voir le premier test. */
const A_VENIR = [];

/**
 * Nos routes en plus du contrat, chacune avec sa raison. La connexion GitHub n'en a pas : elle remet le jeton au
 * front dans le fragment de l'adresse. /api/broadcasting/auth n'est pas sous /api/v1, elle n'est donc pas ici.
 */
const HORS_CONTRAT = [
    'POST /app/ws-test', // cours WebSocket : envoie TestEvent au membre connecté, pour essayer Reverb et Echo
];

/**
 * Nos routes sous /api/v1, écrites comme dans le contrat mais sans le nom des paramètres : {collection} chez
 * nous et {id} dans le contrat sont la même route.
 *
 * @return list<list<string>> une liste d'écritures par route (une par méthode : « PUT|PATCH » en a deux)
 */
function routesDeclarees(): array
{
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v1/')) {
            $routes[] = array_map(
                fn (string $methode) => sansParametres($methode.' /'.substr($route->uri(), strlen('api/v1/'))),
                array_values(array_diff($route->methods(), ['HEAD'])),
            );
        }
    }

    return $routes;
}

function sansParametres(string $route): string
{
    return preg_replace('/\{[a-zA-Z]+\}/', '{}', $route);
}

test('chaque route du contrat est déclarée, sauf celles de la liste A_VENIR', function () {
    $declarees = array_merge(...routesDeclarees());
    $operations = array_keys(ContratApi::lire()->operations());

    $manquantes = array_filter($operations, fn (string $o) => ! in_array(sansParametres($o), $declarees, true));

    // L'égalité marche dans les deux sens : une route oubliée échoue, et une route écrite mais laissée dans
    // A_VENIR aussi.
    expect($operations)->toHaveCount(55)
        ->and(array_values($manquantes))->toBe(A_VENIR);
});

test('aucune de nos routes n\'est en dehors du contrat', function () {
    $contrat = array_map(sansParametres(...), array_keys(ContratApi::lire()->operations()));

    $enTrop = array_filter(routesDeclarees(), fn (array $ecritures) => array_intersect($ecritures, [...$contrat, ...HORS_CONTRAT]) === []);

    expect($enTrop)->toBe([]);
});

test('les routes réservées aux membres répondent 401 sans jeton', function () {
    $reservees = 0;
    foreach (ContratApi::lire()->operations() as $nom => $operation) {
        // « security » vaut [{ jetonMembre: [] }] ; les routes ouvertes aux visiteurs ont aussi « {} ».
        $choix = $operation->security ?? [];
        if (in_array($nom, A_VENIR, true) || count($choix) !== 1 || ! isset($choix[0]->jetonMembre)) {
            continue;
        }

        [$methode, $chemin] = explode(' ', $nom, 2);
        $this->json($methode, '/api/v1'.preg_replace('/\{[a-z]+\}/', '1', $chemin))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertJsonPath('erreurs.0.code', 'ERR_UNAUTHENTICATED');
        $reservees++;
    }

    expect($reservees)->toBeGreaterThan(25); // la boucle a bien trouvé des routes à vérifier
});

/*
| Le vérificateur lui-même : s'il laissait tout passer, les autres tests ne prouveraient rien.
*/

/** Donne au vérificateur une réponse inventée, et renvoie son message d'erreur (null s'il l'accepte). */
function verdict(string $methode, string $uri, int $statut, mixed $corps, array $entetes = []): ?string
{
    try {
        ContratApi::lire()->verifier($methode, $uri, new TestResponse(response()->json($corps, $statut, $entetes)));
    } catch (AssertionFailedError $e) {
        return $e->getMessage();
    }

    return null;
}

test('le vérificateur accepte une bonne réponse et refuse chaque écart', function () {
    $page = ['bibliotheque' => 'exemple', 'adresse' => '0-w1-s1-v1:1', 'texte' => str_repeat('a', 3200)];
    $uri = '/api/v1/pages/0-w1-s1-v1:1?x=1';

    expect(verdict('GET', $uri, 200, $page))->toBeNull()
        ->and(verdict('GET', $uri, 200, ['data' => $page]))->toContain('s\'écarte du contrat')
        ->and(verdict('GET', $uri, 200, [...$page, 'titre' => 'en trop']))->toContain('s\'écarte du contrat')
        ->and(verdict('GET', $uri, 200, [...$page, 'texte' => 'trop court']))->toContain('s\'écarte du contrat')
        ->and(verdict('GET', $uri, 201, $page))->toContain('ne prévoit pas le statut 201')
        // Un code d'erreur inconnu, et un 429 sans Retry-After.
        ->and(verdict('GET', $uri, 422, ['erreurs' => [['code' => 'ERR_AUTRE', 'champ' => null, 'message' => 'x']]]))
        ->toContain('s\'écarte du contrat')
        ->and(verdict('GET', $uri, 429, ['erreurs' => [['code' => 'ERR_TOO_MANY_REQUESTS', 'champ' => null, 'message' => 'x']]]))
        ->toContain('Retry-After')
        // Un chemin exact passe avant un chemin à paramètre : /app/hasard a son propre schéma.
        ->and(verdict('GET', '/api/v1/app/hasard', 200, $page))->toContain('GET /app/hasard')
        // Hors du contrat : rien à comparer.
        ->and(verdict('GET', '/login', 200, ['n\'importe' => 'quoi']))->toBeNull();
});
