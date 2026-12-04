<?php

use App\Exceptions\ErreurApi;
use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
| Le point de départ de l'application : Laravel lit ce fichier à chaque requête (public/index.php) et à chaque
| commande (artisan). Depuis Laravel 11, c'est ici que se règlent les routes, les middlewares et les erreurs
| (il n'y a plus de app/Http/Kernel.php).
*/

// Une requête de l'API (porte réseau et porte application), par opposition au back-office et aux pages.
// Une fonction rangée dans une variable, réutilisée plus bas grâce à « use ($surLApi) ».
$surLApi = fn (Request $request): bool => $request->is('api/*');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Pas de « channels: » ici : routes/channels.php est déclaré une seule fois, dans withBroadcasting().
        health: '/up',
        apiPrefix: 'api/v1', // le contrat commun sert tout sous /api/v1
    )
    // Temps réel (cours WebSocket). Pour rejoindre un channel privé, le front demande la permission à
    // /broadcasting/auth. Par défaut, cette route vit dans le groupe « web » et lit la session : notre front
    // s'authentifie par jeton Bearer, donc on la passe dans le groupe « api » avec auth:sanctum.
    // Préfixe « api » et non « api/v1 » : la route devient /api/broadcasting/auth, hors de l'espace du contrat
    // commun (rien à déclarer aux autres bibliothèques), mais toujours couverte par CORS (api/*) et par nos
    // erreurs JSON ($surLApi). Même limite de débit que le reste de l'API (A10).
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum', 'throttle:api-publique']],
    )
    ->withMiddleware(function (Middleware $middleware) use ($surLApi): void {
        // L'API prend ce qu'elle reçoit, sans rien corriger. Par défaut, Laravel retire les espaces au bord des
        // champs (TrimStrings) et change "" en null : le mode page (3 200 caractères exactement), un passage,
        // un mot de passe ou une adresse (« pas de trim() ») en seraient modifiés. Filament les garde.
        $middleware->trimStrings(except: [$surLApi]);
        $middleware->convertEmptyStringsToNull(except: [$surLApi]);

        // Un visiteur non connecté : l'API répond 401 en JSON, jamais par une redirection. Seul le back-office
        // redirige, vers sa propre page de connexion.
        $middleware->redirectGuestsTo('/admin/login');

        // Derrière ngrok, toutes les requêtes arrivent de notre machine : sans ceci, $request->ip() vaudrait
        // 127.0.0.1 pour tout le monde, et tout le réseau partagerait un seul quota (A10). On ne croit
        // X-Forwarded-For que s'il vient de cette machine : personne ne peut s'inventer une adresse.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Pas de statefulApi() : le contrat impose le jeton Bearer, jamais le cookie de session.
    })
    // Ce qu'on fait d'une exception qui n'a été attrapée nulle part : la réponse au client, et le journal.
    ->withExceptions(function (Exceptions $exceptions) use ($surLApi): void {
        // Sur l'API, toute erreur répond en JSON (jamais une page HTML)…
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $surLApi($request) || $request->expectsJson());

        // … et au format du contrat, { "erreurs": [...] }. La traduction est dans ErreurApi::depuis().
        $exceptions->render(fn (Throwable $e, Request $request) => $surLApi($request)
            ? ErreurApi::depuis($e, $request)?->render()
            : null);

        // Une erreur du client n'a rien à faire dans le journal. Un oubli chez nous (ERR_INVALID_ALPHABET), si.
        $exceptions->dontReport(ErreurApi::class);
        $exceptions->report(fn (ErreurMoteur $e) => ErreurApi::depuisMoteur($e)->statut() !== null ? false : null);
    })->create();
