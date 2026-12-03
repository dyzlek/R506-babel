<?php

use App\Http\Middleware\PasDeCache;
use Illuminate\Support\Facades\Route;

it('envoie exactement « no-store », sans le « private » que Symfony ajoute, et garde les cookies', function () {
    Route::get('/essai-pas-de-cache', fn () => response('ok')->cookie('miette', 'oui'))
        ->middleware(PasDeCache::class);

    $reponse = $this->get('/essai-pas-de-cache')->assertOk()->assertCookie('miette', 'oui', encrypted: false);

    expect($reponse->headers->get('Cache-Control'))->toBe('no-store');
});

it('sans le middleware, Symfony aurait envoyé « no-store, private »', function () {
    Route::get('/essai-sans', fn () => response('ok')->header('Cache-Control', 'no-store'));

    expect($this->get('/essai-sans')->headers->get('Cache-Control'))->toBe('no-store, private');
});
