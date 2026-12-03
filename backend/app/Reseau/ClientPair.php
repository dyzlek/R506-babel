<?php

namespace App\Reseau;

use App\Babel\Contrat;
use App\Enums\EtatBibliotheque;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use Illuminate\Http\Client\ConnectionException; // le pair ne répond pas (éteint, trop lent)
use Illuminate\Http\Client\PendingRequest;      // une requête HTTP en préparation (pas encore envoyée)
use Illuminate\Http\Client\Response;            // la réponse reçue d'un serveur
use Illuminate\Support\Facades\Http;

/**
 * Le client réseau (#34) : le seul endroit qui appelle la porte réseau d'une autre bibliothèque.
 *
 * Les règles du contrat et du livrable 4, appliquées ici une fois pour toutes :
 *  - 2 secondes au plus par appel (connexion comprise) ; au-delà, c'est un échec ;
 *  - la réponse est comparée au contrat (SchemasDuContrat) : hors contrat = échec ;
 *  - au 3e échec de suite, le pair passe hors ligne (A9). Un appel réussi remet le compteur à zéro ;
 *  - un 429 n'est pas un échec : le pair est en ligne mais occupé (503 ERR_PEER_BUSY chez nous) ;
 *  - un pair déjà hors ligne n'est pas appelé : réponse immédiate, sans attendre 2 secondes. Seul le contrôle
 *    régulier (ControlePairs) le rappelle, et le remet en ligne s'il répond.
 *
 * Sécurité : l'URL d'un pair vient de l'annuaire (qui refuse les adresses privées), jamais d'une requête. Un
 * client ne peut donc pas nous faire appeler l'adresse de son choix (SSRF).
 *
 * Exemple : $client->lire($pair, '/identite', 'Identite') fait GET <url du pair>/api/v1/identite et renvoie la
 * réponse décodée, ou lance une ErreurApi si le pair est injoignable, occupé ou hors contrat.
 */
final class ClientPair
{
    public function __construct(private readonly SchemasDuContrat $schemas) {}

    /**
     * GET sur la porte réseau du pair, par exemple « /collections ».
     *
     * Le jeton réseau n'est envoyé que s'il est demandé : seule GET /textes-bannis l'exige (B5).
     *
     * @param  array<string, mixed>  $parametres
     * @return array<mixed> la réponse décodée, conforme au schéma
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE, 503 ERR_PEER_BUSY, 404 ERR_NOT_FOUND si le pair répond 404,
     *                   401 ERR_INVALID_NETWORK_TOKEN s'il refuse notre jeton réseau
     */
    public function lire(Bibliotheque $pair, string $chemin, string $schema, array $parametres = [], ?string $jetonReseau = null): array
    {
        // On passe à appeler() une petite fonction qui dit COMMENT envoyer la requête (ici : un GET,
        // avec le jeton réseau en en-tête seulement s'il y en a un).
        return $this->appeler($pair, $schema, fn (PendingRequest $http) => ($jetonReseau !== null ? $http->withToken($jetonReseau) : $http)
            ->get($chemin, $parametres));
    }

    /**
     * POST sur la porte réseau du pair (POST /recherches, POST /lectures : des lectures, rien n'est écrit chez lui).
     *
     * @param  array<string, mixed>  $corps
     * @return array<mixed>
     *
     * @throws ErreurApi
     */
    public function envoyer(Bibliotheque $pair, string $chemin, string $schema, array $corps): array
    {
        return $this->appeler($pair, $schema, fn (PendingRequest $http) => $http->post($chemin, $corps));
    }

    /** La requête vers un pair, réglée comme le veut le contrat. Sert aussi au contrôle des pairs (Http::pool). */
    public static function requete(PendingRequest $http, Bibliotheque $pair): PendingRequest
    {
        // Chaque méthode règle un détail et renvoie la requête : on peut donc les enchaîner.
        return $http
            ->baseUrl(rtrim($pair->url_actuelle, '/').'/api/v1')  // les chemins seront ajoutés derrière
            ->timeout(Contrat::DELAI_PAIR_MS / 1000)               // 2 secondes au plus pour la réponse
            ->connectTimeout(Contrat::DELAI_PAIR_MS / 1000)        // et 2 secondes au plus pour se connecter
            ->acceptJson()
            // ngrok gratuit montre une page d'avertissement aux navigateurs ; cet en-tête la saute (comme le testeur).
            ->withHeaders(['ngrok-skip-browser-warning' => '1'])
            // Une redirection pourrait mener ailleurs que chez le pair : on ne la suit pas.
            ->withoutRedirecting();
    }

    /** Le pair a répondu dans le contrat : en ligne, compteur à zéro (A9 : « dernier contact »). */
    public static function noterSucces(Bibliotheque $pair): void
    {
        $pair->forceFill([
            'etat' => EtatBibliotheque::EnLigne,
            'echecs_consecutifs' => 0,
            'dernier_contact_le' => now(),
        ])->save();
    }

    /** Un échec de plus ; au 3e de suite, le pair passe hors ligne. */
    public static function noterEchec(Bibliotheque $pair): void
    {
        $echecs = $pair->echecs_consecutifs + 1;
        $pair->forceFill([
            'echecs_consecutifs' => $echecs,
            // 3 échecs ou plus : hors ligne ; sinon l'état ne change pas.
            'etat' => $echecs >= Contrat::ECHECS_AVANT_HORS_LIGNE ? EtatBibliotheque::HorsLigne : $pair->etat,
        ])->save();
    }

    /**
     * Le cœur du client : envoie la requête, puis décide si la réponse est un succès, un échec ou un refus.
     *
     * « callable » : $envoi est une fonction qu'on appelle avec la requête préparée.
     *
     * @param  callable(PendingRequest): Response  $envoi
     * @return array<mixed>
     */
    private function appeler(Bibliotheque $pair, string $schema, callable $envoi): array
    {
        // 1. Un pair hors ligne n'est pas appelé : on répond tout de suite 502.
        if ($pair->etat === EtatBibliotheque::HorsLigne) {
            throw $this->injoignable($pair);
        }

        // 2. L'appel lui-même.
        try {
            $reponse = $envoi(self::requete(Http::createPendingRequest(), $pair));
        } catch (ConnectionException) {
            // Éteint, adresse qui ne répond pas, ou plus de 2 secondes.
            self::noterEchec($pair);

            throw $this->injoignable($pair);
        }

        // 3. 429 Too Many Requests : le pair est là mais occupé.
        if ($reponse->status() === 429) {
            throw $this->occupe($pair, $reponse); // pas un échec : le compteur ne bouge pas
        }

        // 4. Une erreur dans les formes du contrat : le pair va bien, c'est la demande qui ne passe pas.
        // 401 : il refuse notre jeton réseau. 404 : ce qu'on demande n'existe pas chez lui (une collection…).
        if (in_array($reponse->status(), [401, 404], true) && $this->schemas->respecte($reponse->object(), 'ReponseErreur')) {
            self::noterSucces($pair);

            throw $reponse->status() === 401
                ? ErreurApi::une('ERR_INVALID_NETWORK_TOKEN', null, 'La bibliothèque '.$pair->identifiant.' refuse notre jeton réseau.')
                : ErreurApi::introuvable();
        }

        // 5. Une réponse 200 qui respecte le schéma attendu : succès. Sinon : échec.
        // json_decode sans « true » : le validateur JSON Schema distingue ainsi un objet {} d'une liste [].
        $corps = $reponse->status() === 200 ? json_decode($reponse->body()) : null;
        if ($corps === null || ! $this->schemas->respecte($corps, $schema)) {
            self::noterEchec($pair);

            throw $this->injoignable($pair);
        }

        self::noterSucces($pair);

        // ->json() décode la réponse en tableaux PHP, plus pratiques pour la suite.
        return (array) $reponse->json();
    }

    /** L'erreur 502 du contrat : le pair ne répond pas (ou répond hors contrat). */
    private function injoignable(Bibliotheque $pair): ErreurApi
    {
        return ErreurApi::une('ERR_PEER_UNREACHABLE', 'bibliotheque', 'La bibliothèque '.$pair->identifiant.' ne répond pas.');
    }

    /** 503 chez nous, en transmettant son Retry-After s'il en donne un. */
    private function occupe(Bibliotheque $pair, Response $reponse): ErreurApi
    {
        // Retry-After : le nombre de secondes à attendre avant de réessayer.
        $attente = (int) $reponse->header('Retry-After');

        return ErreurApi::une(
            'ERR_PEER_BUSY',
            'bibliotheque',
            'La bibliothèque '.$pair->identifiant.' est occupée, réessayez plus tard.',
            $attente >= 1 ? ['Retry-After' => (string) $attente] : [],
        );
    }
}
