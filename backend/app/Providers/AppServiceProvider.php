<?php

namespace App\Providers;

use App\Babel\Contrat;
use App\Models\Reglage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Les réglages de l'application, lus au démarrage de chaque requête.
 * Le moteur n'est pas enregistré ici : son paquet le fait tout seul (découverte automatique de Laravel).
 */
// Un « service provider » : Laravel l'appelle au démarrage. register() sert à déclarer des services,
// boot() à régler l'application une fois tout chargé.
class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Les dates sont immuables : $date->addDay() renvoie une nouvelle date au lieu de modifier l'ancienne.
        Date::use(CarbonImmutable::class);

        // N+1 : hors production, lire une relation non chargée par with() / load() lève une exception au lieu de
        // lancer en silence une requête par ligne. En production, on ne casse pas une page pour ça.
        Model::preventLazyLoading(! app()->isProduction());

        // En production, interdit migrate:fresh et compagnie : ils effaceraient la base.
        DB::prohibitDestructiveCommands(app()->isProduction());

        // La même règle de mot de passe partout : celle du contrat.
        Password::defaults(fn (): Password => Password::min(Contrat::MOT_DE_PASSE_MIN));

        // Le contrat renvoie l'objet directement ; par défaut, Laravel le mettrait dans { "data": … }.
        JsonResource::withoutWrapping();

        // A2, à chaque requête : le jeton d'un compte suspendu ne vaut plus rien, comme un jeton inconnu (401).
        // suspendre() efface déjà ses jetons ; ce contrôle couvre aussi une suspension posée autrement
        // (tinker, base modifiée à la main). Pas de 403 ici : le contrat ne le prévoit qu'à la connexion.
        // Sanctum appelle cette fonction pour chaque jeton reçu : $valide dit s'il est bon et pas expiré ;
        // on ajoute « et son compte n'est pas suspendu ». tokenable : le compte à qui appartient le jeton.
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $jeton, bool $valide): bool => $valide
                && ! ($jeton->tokenable instanceof User && $jeton->tokenable->estSuspendu()),
        );

        $this->limitesDeDebit();
    }

    /**
     * A10 : les limites nommées de routes/api.php (throttle:api-publique, publications, connexion).
     *
     * Le quota se lit dans les réglages : l'administrateur le change dans le back-office, sans redéployer.
     * On compte par membre s'il est connecté, sinon par adresse IP. Un nom de limite = un compteur.
     */
    private function limitesDeDebit(): void
    {
        // ($id = …) !== null : range l'id du membre dans $id ET teste s'il existe, en une fois.
        $client = fn (Request $request): string => ($id = auth('sanctum')->id()) !== null
            ? 'membre:'.$id
            : 'ip:'.$request->ip();

        // Les lectures. Un compteur par porte : naviguer dans l'application ne doit pas entamer les 60 requêtes
        // par minute que le contrat promet à chaque IP sur la porte réseau.
        // RateLimiter::for(nom, fn) : la limite que « throttle:nom » applique. ->by(clé) : un compteur par clé.
        RateLimiter::for('api-publique', fn (Request $request) => Limit::perMinute(Reglage::quotaApi())
            ->by(($request->is('api/v1/app/*') ? 'application|' : 'reseau|').$client($request)));

        // Les actions sans compte qui écrivent (liens courts, signalements, recherche réseau) : plus serré, à part.
        RateLimiter::for('publications', fn (Request $request) => Limit::perMinute(Reglage::quotaPublications())
            ->by($client($request)));

        // M1 : contre les mots de passe essayés à la chaîne. Deux compteurs, le premier dépassé donne un 429 :
        // par email et IP (un compte visé), et par IP seule (la même personne qui essaie plein d'emails).
        RateLimiter::for('connexion', function (Request $request) {
            $email = is_string($request->input('email')) ? Str::lower($request->input('email')) : '';

            return [
                // sha1 de l'email : la clé du compteur (rangée dans le cache) ne contient pas l'email en clair.
                Limit::perMinute(5)->by('connexion:'.sha1($email).'|'.$request->ip()),
                Limit::perMinute(30)->by('connexion:'.$request->ip()),
            ];
        });
    }
}
