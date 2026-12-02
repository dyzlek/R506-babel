<?php

use App\Babel\Validateur;
use Babel\Moteur\Moteur;

// V4 · V5 · V6 · B2 : chercher un texte. Le serveur normalise toujours (F3), puis appelle chercher (F2).
// Deux portes, même réponse : POST /api/v1/recherches (pairs) et POST /api/v1/app/recherches (application web).
// Référence : docs/contrat/openapi.yaml, et docs/cahier-des-charges.md, livrable 2, F2 et F3.

function chercher(array $corps, string $porte = '/api/v1/recherches')
{
    return test()->postJson($porte, $corps);
}

it('renvoie notre bibliothèque, le texte normalisé, le mode et l\'adresse, sur les deux portes', function (string $porte) {
    chercher(['texte' => 'Où est passé l\'été ?', 'mode' => 'exact'], $porte)
        ->assertOk()
        ->assertExactJsonStructure(['bibliotheque', 'texte_normalise', 'mode', 'adresse'])
        ->assertJsonPath('texte_normalise', 'ou est passe l ete')
        ->assertJsonPath('mode', 'exact');
})->with(['/api/v1/recherches', '/api/v1/app/recherches']);

it('renvoie une adresse de page valide dont la page contient le texte', function (string $mode) {
    $adresse = chercher(['texte' => 'Où est passé l\'été ?', 'mode' => $mode])->json('adresse');

    expect(app(Validateur::class)->validerPage($adresse)->valide)->toBeTrue()
        ->and(app(Moteur::class)->lire($adresse))->toContain('ou est passe l ete');
})->with(['exact', 'bruit']);

it('met le texte seul en mode exact et l\'entoure de caractères en mode bruit', function () {
    $moteur = app(Moteur::class);
    $exacte = $moteur->lire(chercher(['texte' => 'bonjour', 'mode' => 'exact'])->json('adresse'));
    $bruitee = $moteur->lire(chercher(['texte' => 'bonjour', 'mode' => 'bruit'])->json('adresse'));

    expect(trim(str_replace('bonjour', '', $exacte)))->toBe('')
        ->and(trim(str_replace('bonjour', '', $bruitee)))->not->toBe('');
});

it('donne toujours la même adresse pour le même texte et le même mode, bruit compris', function (string $mode) {
    $premiere = chercher(['texte' => 'la bibliotheque', 'mode' => $mode])->json('adresse');

    expect(chercher(['texte' => 'la bibliotheque', 'mode' => $mode])->json('adresse'))->toBe($premiere);
})->with(['exact', 'bruit']);

it('normalise sur le serveur : deux écritures de la même phrase mènent à la même page', function () {
    $brute = chercher(['texte' => "  OÙ EST\npassé L'ÉTÉ ?!  ", 'mode' => 'exact']);
    $propre = chercher(['texte' => 'ou est passe l ete', 'mode' => 'exact']);

    expect($brute->json('texte_normalise'))->toBe('ou est passe l ete')
        ->and($brute->json('adresse'))->toBe($propre->json('adresse'));
});

it('accepte un texte de 3 200 caractères exactement', function () {
    chercher(['texte' => str_repeat('a', Moteur::LONGUEUR_PAGE), 'mode' => 'exact'])->assertOk();
});

it('mode page : retrouve l\'adresse d\'une page entière, sans toucher à ses espaces', function (string $adresse) {
    $texte = app(Moteur::class)->lire($adresse);

    chercher(['texte' => $texte, 'mode' => 'page'])
        ->assertOk()
        ->assertJsonPath('adresse', $adresse)
        ->assertJsonPath('texte_normalise', $texte);
})->with([
    'une page quelconque' => 'k3x-w2-s4-v17:205',
    // Sans espaces au bord, ce test passerait même si le serveur les enlevait. Cette page en est pleine.
    'la page de 3 200 espaces' => fn () => app(Moteur::class)->chercher(str_repeat(' ', Moteur::LONGUEUR_PAGE), 'page'),
]);

it('répond 422 avec une seule erreur : le mode, puis le texte vide, puis la longueur', function (array $corps, string $code, string $champ) {
    foreach (['/api/v1/recherches', '/api/v1/app/recherches'] as $porte) {
        chercher($corps, $porte)
            ->assertStatus(422)
            ->assertJsonPath('erreurs.*.code', [$code])
            ->assertJsonPath('erreurs.*.champ', [$champ]);
    }
})->with([
    'texte absent' => [['mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
    'texte null' => [['texte' => null, 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
    'texte vide' => [['texte' => '', 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
    'vide après conversion' => [['texte' => '?! 123', 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
    'texte qui n\'est pas une chaîne' => [['texte' => ['a'], 'mode' => 'exact'], 'ERR_INVALID_PARAMETER', 'texte'],
    'trop long après conversion' => [['texte' => str_repeat('a', 3201), 'mode' => 'exact'], 'ERR_TEXT_TOO_LONG', 'texte'],
    'page vide' => [['texte' => '', 'mode' => 'page'], 'ERR_EMPTY_QUERY', 'texte'],
    'page trop courte' => [['texte' => 'a', 'mode' => 'page'], 'ERR_INVALID_PAGE_LENGTH', 'texte'],
    'page trop longue' => [['texte' => str_repeat('a', 3201), 'mode' => 'page'], 'ERR_INVALID_PAGE_LENGTH', 'texte'],
    'mode inconnu' => [['texte' => 'a', 'mode' => 'flou'], 'ERR_UNKNOWN_MODE', 'mode'],
    'mode absent' => [['texte' => 'a'], 'ERR_UNKNOWN_MODE', 'mode'],
    'mode en majuscules' => [['texte' => 'a', 'mode' => 'EXACT'], 'ERR_UNKNOWN_MODE', 'mode'],
    'mode qui n\'est pas une chaîne' => [['texte' => 'a', 'mode' => 0], 'ERR_UNKNOWN_MODE', 'mode'],
    'tout manque : le mode d\'abord' => [[], 'ERR_UNKNOWN_MODE', 'mode'],
]);

it('ne recopie pas l\'entrée brute dans les messages d\'erreur', function () {
    $reponse = chercher(['texte' => 'a', 'mode' => '<script>']);

    expect($reponse->status())->toBe(422)
        ->and($reponse->getContent())->not->toContain('script');
});

it('a un nom de route par porte', function () {
    expect(route('api.recherches', absolute: false))->toBe('/api/v1/recherches')
        ->and(route('api.app.recherches', absolute: false))->toBe('/api/v1/app/recherches');
});
