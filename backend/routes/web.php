<?php

use App\Http\Controllers\Auth\GithubController;
use App\Http\Middleware\PasDeCache;
use Illuminate\Support\Facades\Route;

// web.php : les pages du site (avec session et cookies), à l'inverse de api.php. Route::view affiche une vue
// Blade (resources/views/welcome.blade.php) sans passer par un contrôleur.
Route::view('/', 'welcome')->name('home');

// La seule page de connexion du serveur est celle du back-office (Filament). L'ancienne /login (starter kit,
// retiré) y mène, pour un lien ou un favori resté sur l'ancienne adresse. Les membres se connectent par l'API.
Route::redirect('login', '/admin/login');

// Connexion avec GitHub (issue #4). Dans web.php : la session garde le state entre l'aller et le retour.
// Hors du groupe auth (on n'est pas encore connecté) ; throttle avec son propre préfixe.
// guest : réservé à qui n'est pas connecté. throttle:10,1,oauth : 10 requêtes par minute, compteur « oauth ».
Route::middleware(['guest', 'throttle:10,1,oauth'])->prefix('auth/github')->name('auth.github.')->group(function () {
    Route::get('redirect', [GithubController::class, 'redirect'])->name('redirect');
    Route::get('callback', [GithubController::class, 'callback'])->middleware(PasDeCache::class)->name('callback');
});
