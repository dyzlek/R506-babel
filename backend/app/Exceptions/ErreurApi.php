<?php

namespace App\Exceptions;

use App\Babel\ResultatValidation;
use Babel\Moteur\Erreur\ErreurMoteur;
use Exception;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Une réponse d'erreur au format du contrat : { "erreurs": [ { "code", "champ", "message" }, … ] }.
 *
 * Toutes les bibliothèques répondent une erreur sous la même forme. Le code et le champ font partie du
 * contrat (docs/contrat/openapi.yaml, « La forme des erreurs » et CodeErreur) ; le message est libre.
 *
 * Trois parties : fabriquer une erreur, traduire celles de Laravel et du moteur, répondre.
 */
// final : personne ne peut hériter de cette classe. extends Exception : on peut la lancer avec « throw ».
// Une exception interrompt le code en cours et remonte jusqu'à ce que quelqu'un l'attrape : ici, Laravel,
// qui appelle render() (en bas) pour fabriquer la réponse JSON.
final class ErreurApi extends Exception
{
    /**
     * Le statut HTTP de chaque code : les 21 codes du contrat, pas un de plus. Un code absent
     * (ERR_INVALID_ALPHABET, ERR_LIBRARY_LIMIT…) n'est pas une erreur du client : il ne doit jamais
     * arriver jusqu'à une réponse.
     */
    private const STATUTS = [
        // Adresses et recherche : les codes du moteur (F1, F2) et de valider (F5).
        'ERR_INVALID_ADDRESS_SYNTAX' => 422,
        'ERR_INVALID_HEX_CHARS' => 422,
        'ERR_OUT_OF_BOUNDS' => 404, // seul dans la liste, sinon 422 : voir statut()
        'ERR_EMPTY_QUERY' => 422,
        'ERR_TEXT_TOO_LONG' => 422,
        'ERR_UNKNOWN_MODE' => 422,
        'ERR_INVALID_PAGE_LENGTH' => 422,
        // Requêtes et ressources.
        'ERR_INVALID_PARAMETER' => 422,
        'ERR_INVALID_IMPORT' => 422,
        'ERR_NOT_FOUND' => 404,
        'ERR_UNKNOWN_LIBRARY' => 404,
        'ERR_SHORT_LINK_EXPIRED' => 410, // Gone : le lien a existé, il ne mène plus nulle part
        'ERR_ALREADY_EXISTS' => 409, // Conflict : la requête est bien formée, mais contredit l'état actuel
        // Comptes et jetons.
        'ERR_UNAUTHENTICATED' => 401,
        'ERR_INVALID_CREDENTIALS' => 401,
        'ERR_INVALID_NETWORK_TOKEN' => 401,
        'ERR_ACCOUNT_SUSPENDED' => 403,
        'ERR_REGISTRATION_CLOSED' => 403,
        // Quota et réseau.
        'ERR_TOO_MANY_REQUESTS' => 429,
        'ERR_PEER_UNREACHABLE' => 502,
        'ERR_PEER_BUSY' => 503,
    ];

    /**
     * @param  list<array{code: string, champ: ?string, message: string}>  $erreurs
     * @param  array<string, string>  $entetes  par exemple Retry-After pour un 429, ou WWW-Authenticate pour un 401
     */
    // « public readonly » dans le constructeur : la propriété $this->erreurs est créée et remplie d'un coup,
    // lisible de l'extérieur, jamais modifiable ensuite.
    public function __construct(
        public readonly array $erreurs,
        private readonly array $entetes = [],
    ) {
        // Le message de l'exception reste générique : il peut finir dans les logs, jamais l'entrée du client.
        parent::__construct('Erreur renvoyée au client');
    }

    /* ========== 1. Fabriquer une erreur (dans un contrôleur : throw ErreurApi::…) ========== */

    /**
     * Le cas le plus courant : une seule erreur.
     *
     * @param  array<string, string>  $entetes
     */
    // Une « fabrique » : ErreurApi::une(...) est plus lisible que new ErreurApi([[...]]). « = [] » : valeur
    // par défaut si on ne passe pas l'argument.
    public static function une(string $code, ?string $champ, string $message, array $entetes = []): self
    {
        return new self([['code' => $code, 'champ' => $champ, 'message' => $message]], $entetes);
    }

    /** Un champ ou un paramètre refusé (422), quand une règle de validation de Laravel ne suffit pas. */
    public static function parametre(?string $champ, string $message): self
    {
        return self::une('ERR_INVALID_PARAMETER', $champ, $message);
    }

    /**
     * Ressource inconnue, privée, masquée ou d'un autre membre : toujours la même réponse (404), pour ne
     * rien laisser deviner.
     */
    public static function introuvable(?string $champ = null): self
    {
        return self::une('ERR_NOT_FOUND', $champ, 'Cette ressource n\'existe pas.');
    }

    /** Jeton de session absent, invalide ou révoqué. */
    public static function nonConnecte(): self
    {
        return self::une('ERR_UNAUTHENTICATED', null, 'Connectez-vous pour continuer.', ['WWW-Authenticate' => 'Bearer']);
    }

    /** Les erreurs de notre fonction valider() (F5), déjà au format du contrat. */
    public static function depuisValidation(ResultatValidation $resultat): self
    {
        return new self($resultat->erreurs);
    }

    /* ========== 2. Traduire les erreurs de Laravel et du moteur (appelé par bootstrap/app.php) ========== */

    /** null : ce n'est pas une erreur du client, Laravel répond 500 et l'écrit dans le journal. */
    public static function depuis(Throwable $e, Request $request): ?self
    {
        // match (true) : la première ligne dont la condition est vraie gagne. instanceof : « est-ce un objet de
        // cette classe (ou d'une classe fille) ? ». L'ordre compte.
        return match (true) {
            // Le moteur : versTableau() donne déjà code, champ, message. CleInvalide n'en est pas une : 500.
            $e instanceof ErreurMoteur => self::depuisMoteur($e),
            // FormRequest et Validator : ERR_INVALID_PARAMETER, une erreur par champ.
            $e instanceof ValidationException => self::depuisLaravel($e),
            // auth:sanctum sans jeton valide.
            $e instanceof AuthenticationException => self::nonConnecte(),
            // Quota dépassé (throttle), en gardant l'en-tête Retry-After. Avant HttpException, dont il hérite.
            $e instanceof ThrottleRequestsException => self::une('ERR_TOO_MANY_REQUESTS', null, 'Trop de requêtes : réessayez plus tard.', $e->getHeaders()),
            $e instanceof HttpExceptionInterface => self::depuisHttp($e, $request),
            default => null,
        };
    }

    public static function depuisMoteur(ErreurMoteur $erreur): self
    {
        return new self($erreur->versTableau());
    }

    /**
     * Les erreurs de validation de Laravel ({ message, errors }) au format du contrat : toutes d'un coup,
     * une par champ, avec le code ERR_INVALID_PARAMETER.
     */
    public static function depuisLaravel(ValidationException $exception): self
    {
        $erreurs = [];
        foreach ($exception->errors() as $champ => $messages) {
            $champ = (string) $champ;

            // « cible » absente entraîne aussi « cible.type » absent : une seule erreur suffit, sur le parent.
            foreach (array_keys($erreurs) as $refuse) {
                if (str_starts_with($champ, $refuse.'.')) {
                    continue 2; // passe au champ suivant de la boucle extérieure (2 boucles plus haut)
                }
            }

            $erreurs[$champ] = [
                'code' => 'ERR_INVALID_PARAMETER',
                // Laravel écrit « pages.3.adresse », le contrat « pages[3].adresse ».
                'champ' => preg_replace('/\.(\d+)/', '[$1]', $champ),
                'message' => $messages[0],
            ];
        }

        // array_values : oublie les clés (les noms de champs) pour obtenir une simple liste [0, 1, 2…].
        return new self(array_values($erreurs));
    }

    /**
     * Les exceptions HTTP de Laravel : modèle introuvable, Policy qui répond denyAsNotFound(), route inconnue (404),
     * méthode absente du contrat (405, donc une route inconnue), corps trop gros pour PHP (413).
     */
    private static function depuisHttp(HttpExceptionInterface $e, Request $request): ?self
    {
        return match ($e->getStatusCode()) {
            404, 405 => self::introuvable(match (true) {
                $request->route('slug') !== null => 'slug',
                // Le contrat nomme toujours {id} ce que nos routes appellent {collection}, {annotation}…
                (bool) $request->route()?->parameters() => 'id',
                default => null, // route inconnue
            }),
            // PHP a son propre plafond (post_max_size) : pour accepter 10 Mo à l'import, il doit être plus haut.
            413 => $request->is('api/v1/app/moi/import')
                ? self::une('ERR_INVALID_IMPORT', null, 'Le fichier est trop volumineux.')
                : self::parametre(null, 'Le corps de la requête est trop volumineux.'),
            default => null, // un vrai 500 reste un 500 : il doit se voir
        };
    }

    /* ========== 3. Répondre ========== */

    /** Le code de la première erreur, pour décider sans relire la liste (ERR_PEER_BUSY, ERR_NOT_FOUND…). */
    public function code(): string
    {
        return $this->erreurs[0]['code'] ?? '';
    }

    /**
     * Une réponse ne porte qu'un statut : 422 dès qu'une erreur de forme figure dans la liste,
     * 404 quand il ne reste que ERR_OUT_OF_BOUNDS. null : la liste contient un code qui signale
     * un bug chez nous, la réponse sera un 500 ordinaire (et l'erreur ira dans les logs).
     */
    public function statut(): ?int
    {
        // array_map applique la fonction à chaque erreur : on obtient la liste de leurs statuts.
        $statuts = array_map(fn (array $erreur) => self::STATUTS[$erreur['code']] ?? null, $this->erreurs);

        if ($statuts === [] || in_array(null, $statuts, true)) {
            return null;
        }

        return in_array(422, $statuts, true) ? 422 : max($statuts);
    }

    /**
     * Laravel l'appelle tout seul quand un contrôleur lance l'exception ; bootstrap/app.php aussi, pour les
     * erreurs traduites par depuis(). null : Laravel reprend la main et répond 500.
     */
    public function render(): ?JsonResponse
    {
        $statut = $this->statut();
        if ($statut === null) {
            return null;
        }

        // Chaque erreur a les trois clés, champ à null quand il n'y en a pas (un quota dépassé, par exemple).
        $erreurs = array_map(fn (array $erreur) => [
            'code' => $erreur['code'],
            'champ' => $erreur['champ'] ?? null,
            'message' => $erreur['message'],
        ], $this->erreurs);

        // response()->json(données, statut HTTP, en-têtes) : la réponse JSON que reçoit le client.
        return response()->json(['erreurs' => $erreurs], $statut, $this->entetes);
    }
}
