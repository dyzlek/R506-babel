<?php

namespace App\Providers\Filament;

use App\Filament\AvatarInitiales;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Le back-office (Filament) sur /admin : comptes, signalements, textes bannis, réseau, réglages.
 *
 * Ressources, pages et widgets sont trouvés tout seuls dans app/Filament (discover…) : en ajouter un, c'est
 * créer le fichier, rien à déclarer ici.
 */
// Un service provider propre à Filament : panel() décrit le back-office par une suite d'appels enchaînés.
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Sa propre page de connexion : même table users, même mot de passe. Qui entre : User::canAccessPanel()
            // (administrateur non suspendu), la même définition de l'admin que l'API.
            ->login()
            ->defaultAvatarProvider(AvatarInitiales::class) // initiales dessinées ici, pas chez ui-avatars.com
            ->colors(['primary' => Color::Amber])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->pages([Dashboard::class])
            ->widgets([AccountWidget::class])
            // À l'inverse de l'API (jeton Bearer, sans état), le back-office est un site classique : une session dans
            // un cookie chiffré, donc une protection CSRF (PreventRequestForgery) contre un autre site qui voudrait
            // agir avec cette session. Le reste est la liste fournie par Filament.
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class, // la session est coupée si le mot de passe change
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]); // toute page du back-office demande d'être connecté
    }
}
