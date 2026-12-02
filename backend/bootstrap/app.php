<?php

use App\Exceptions\ErreurApi;
use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Le contrat commun sert toutes les routes sous /api/v1 (l'application web sous /api/v1/app).
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // L'API prend ce qu'elle reçoit, sans rien corriger. Par défaut, Laravel retire les espaces au bord
        // de chaque champ (TrimStrings) et change "" en null (ConvertEmptyStringsToNull) : le mode page
        // (3 200 caractères exactement), le passage d'un lien court, un mot de passe et même une adresse
        // (« pas de trim() ») en seraient modifiés. Filament garde ces deux middlewares.
        $api = fn (Request $request): bool => $request->is('api/*');
        $middleware->trimStrings(except: [$api]);
        $middleware->convertEmptyStringsToNull(except: [$api]);

        // Un visiteur non connecté : l'API répond 401 en JSON (withExceptions plus bas), jamais par une redirection.
        // Seul le back-office redirige, vers sa propre page de connexion (il n'y a pas d'autre page « login »).
        $middleware->redirectGuestsTo('/admin/login');

        // Derrière ngrok, toutes les requêtes arrivent de notre propre machine : sans ceci, $request->ip()
        // vaudrait 127.0.0.1 pour tout le monde, et les 10 bibliothèques partageraient un seul quota (A10).
        // On ne croit l'en-tête X-Forwarded-For que s'il vient de cette machine : un visiteur qui nous
        // appelle directement ne peut pas s'inventer une adresse pour contourner la limite.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Pas de statefulApi() : le contrat impose le jeton Bearer (createToken()), jamais le cookie de
        // session. L'API reste donc sans session ni CSRF, la même pour Angular, Bruno et le testeur.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $api = fn (Request $request): bool => $request->is('api/*');

        // Une route inconnue ou une exception répond en JSON sur l'API, jamais par une page HTML.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $api($request) || $request->expectsJson());

        // Erreurs du moteur : traduites une fois pour toutes au format commun (versTableau() donne déjà
        // code, champ, message). Les contrôleurs n'ont pas à les attraper.
        // CleInvalide n'est pas une ErreurMoteur : elle n'est jamais traduite et reste un 500 (erreur d'installation).
        $exceptions->render(fn (ErreurMoteur $e, Request $request) => $api($request)
            ? ErreurApi::depuisMoteur($e)->reponse()
            : null);

        // Une erreur du client n'a rien à faire dans les logs. Un oubli chez nous (ERR_INVALID_ALPHABET), si :
        // renvoyer false arrête le journal, ne rien renvoyer le laisse écrire.
        $exceptions->report(function (ErreurMoteur $e) {
            if (ErreurApi::depuisMoteur($e)->statut() !== null) {
                return false;
            }
        });
        $exceptions->dontReport(ErreurApi::class);

        // Les erreurs de Laravel, sur l'API seulement (les pages Blade et Filament gardent les leurs).
        // FormRequest et Validator : ERR_INVALID_PARAMETER, une erreur par champ.
        $exceptions->render(fn (ValidationException $e, Request $request) => $api($request)
            ? ErreurApi::depuisLaravel($e)->reponse()
            : null);

        // auth:sanctum sans jeton valide.
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $api($request)
            ? ErreurApi::nonConnecte()->reponse()
            : null);

        // Quota dépassé (middleware throttle) : même forme, en gardant l'en-tête Retry-After.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $api($request)
            ? ErreurApi::une('ERR_TOO_MANY_REQUESTS', null, 'Trop de requêtes : réessayez plus tard.', $e->getHeaders())->reponse()
            : null);

        // Le reste arrive ici sous forme d'exception HTTP : modèle introuvable, Policy qui répond
        // denyAsNotFound(), route inconnue (404), méthode absente du contrat (405, donc une route inconnue),
        // corps plus gros que ce que PHP accepte (413).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($api) {
            if (! $api($request)) {
                return null;
            }

            return match ($e->getStatusCode()) {
                404, 405 => ErreurApi::introuvable(match (true) {
                    $request->route('slug') !== null => 'slug',
                    // Le contrat nomme toujours {id} ce que nos routes appellent {collection}, {annotation}…
                    (bool) $request->route()?->parameters() => 'id',
                    default => null, // route inconnue
                })->reponse(),
                // PHP a son propre plafond (post_max_size) : pour accepter 10 Mo à l'import, il doit être plus haut.
                413 => ($request->is('api/v1/app/moi/import')
                    ? ErreurApi::une('ERR_INVALID_IMPORT', null, 'Le fichier est trop volumineux.')
                    : ErreurApi::parametre(null, 'Le corps de la requête est trop volumineux.'))->reponse(),
                default => null, // un vrai 500 reste un 500 : il doit se voir
            };
        });
    })->create();
