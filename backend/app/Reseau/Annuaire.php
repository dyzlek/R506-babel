<?php

namespace App\Reseau;

use App\Babel\Contrat;
use App\Enums\EtatBibliotheque;
use App\Models\Bibliotheque;
use Carbon\CarbonInterface;                       // le type commun à toutes les dates Carbon
use Illuminate\Http\Client\ConnectionException;  // lancée quand le serveur appelé ne répond pas
use Illuminate\Support\Carbon;                    // la classe de dates de Laravel
use Illuminate\Support\Facades\Http;              // le client HTTP de Laravel, pour appeler un autre serveur
use Illuminate\Support\Facades\Log;               // écrire dans storage/logs/laravel.log
use RuntimeException;

/**
 * L'annuaire du réseau (mrll.fr/babel) : un carnet d'adresses. On s'y annonce au démarrage puis toutes les
 * 5 minutes ; en retour, il donne l'adresse des autres bibliothèques. Aucune page ni recherche ne passe par lui.
 *
 * Ce qu'on garde de chaque pair dans BIBLIOTHEQUE : son URL (elle change à chaque redémarrage de ngrok gratuit),
 * son nom, l'empreinte de sa clé (cle_changee_le si elle change, A9) et la date de sa dernière annonce
 * (vue_annuaire_le). Un pair est « en ligne pour l'annuaire » s'il s'est annoncé depuis moins de 15 minutes.
 *
 * Appelé par la commande « php artisan reseau:annoncer », lancée toutes les 5 minutes par le planificateur.
 */
final class Annuaire
{
    /**
     * POST {annuaire}/api/v1/annonce, avec le secret d'annonce et notre URL publique (APP_URL).
     *
     * @return array{pairs: int, avertissements: list<string>}
     *
     * @throws RuntimeException si l'annuaire refuse l'annonce (le message dit pourquoi, sans le secret)
     */
    public function annoncer(): array
    {
        // Le secret d'annonce est dans le .env (lu par config/bibliotheque.php), jamais dans le code.
        $secret = (string) config('bibliotheque.secret_annonce');
        if ($secret === '') {
            throw new RuntimeException('BABEL_SECRET_ANNONCE est vide dans le .env : impossible de s\'annoncer.');
        }

        try {
            // withToken : ajoute l'en-tête « Authorization: Bearer <secret> » ; acceptJson : on veut du JSON.
            $reponse = Http::withToken($secret)
                ->acceptJson()
                ->timeout(10) // l'annuaire appelle notre /identite (4 s au plus) avant de répondre
                ->post(rtrim((string) config('bibliotheque.annuaire'), '/').'/api/v1/annonce', [
                    // Sans /api/v1 ni barre finale, comme le demande l'annuaire.
                    'url' => rtrim((string) config('app.url'), '/'),
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('L\'annuaire ne répond pas : '.$e->getMessage());
        }

        // successful() : vrai pour un statut 2xx. Sinon on explique le refus avec le code d'erreur reçu.
        if (! $reponse->successful()) {
            $erreur = $reponse->json('erreurs.0'); // le premier élément de la liste « erreurs » de la réponse
            throw new RuntimeException(sprintf(
                'Annonce refusée (%d %s) : %s',
                $reponse->status(),
                is_array($erreur) ? ($erreur['code'] ?? '') : '',
                is_array($erreur) ? ($erreur['message'] ?? '') : $reponse->body(),
            ));
        }

        // L'annuaire renvoie la liste des pairs : on range chacun, et on compte ceux qu'on a gardés.
        $pairs = $reponse->json('pairs');
        $retenus = 0;
        foreach (is_array($pairs) ? $pairs : [] as $pair) {
            $retenus += (int) (is_array($pair) && $this->enregistrer($pair));
        }

        // Ce que l'annuaire reproche à notre GET /identite : l'annonce réussit quand même, mais il faut le corriger.
        $avertissements = array_values(array_filter((array) $reponse->json('avertissements', []), 'is_string'));
        foreach ($avertissements as $avertissement) {
            Log::warning('Annuaire : '.$avertissement);
        }

        return ['pairs' => $retenus, 'avertissements' => $avertissements];
    }

    /**
     * Range un pair donné par l'annuaire. Ce qui vient du réseau est vérifié avant d'être écrit : un identifiant
     * ou une URL mal formés sont ignorés.
     *
     * @param  array<mixed>  $pair
     */
    private function enregistrer(array $pair): bool
    {
        $identifiant = $pair['identifiant'] ?? null;
        $url = $pair['url'] ?? null;
        // On refuse : un identifiant mal formé, une URL qui n'est pas http(s), ou notre propre identifiant.
        if (! is_string($identifiant) || preg_match(Contrat::IDENTIFIANT, $identifiant) !== 1
            || ! is_string($url) || ! preg_match('#\Ahttps?://[^\s/?\#]+(/[^\s?\#]*)?\z#', $url)
            || $identifiant === Bibliotheque::locale()->identifiant) {
            return false;
        }

        // La ligne de ce pair en base, ou une nouvelle (pas encore enregistrée).
        $bibliotheque = Bibliotheque::query()->firstOrNew(['identifiant' => $identifiant]);
        if ($bibliotheque->est_locale) {
            return false;
        }

        // L'empreinte de sa clé, si elle est bien formée (64 caractères hexadécimaux).
        $empreinte = $pair['empreinte_cle'] ?? null;
        if (is_string($empreinte) && preg_match('/\A[0-9a-f]{64}\z/', $empreinte) === 1) {
            // A9 : la clé a changé, les adresses enregistrées vers ce pair ne désignent plus les mêmes textes.
            if ($bibliotheque->empreinte_cle !== null && $bibliotheque->empreinte_cle !== $empreinte) {
                $bibliotheque->cle_changee_le = now();
            }
            $bibliotheque->empreinte_cle = $empreinte;
        }

        $nom = $pair['nom'] ?? null;
        $bibliotheque->fill([
            // Un nom valable (coupé à 100 caractères), sinon l'ancien, sinon l'identifiant.
            'nom' => is_string($nom) && $nom !== '' ? mb_substr($nom, 0, Contrat::NOM_BIBLIOTHEQUE_MAX) : ($bibliotheque->nom ?? $identifiant),
            'url_actuelle' => rtrim($url, '/'),
            'vue_annuaire_le' => $this->derniereAnnonce($pair) ?? $bibliotheque->vue_annuaire_le,
        ]);
        // Nouveau pair, ou nouvelle URL (ngrok redémarré) : ce qu'on savait de l'ancienne adresse ne vaut plus.
        // isDirty('url_actuelle') : vrai si cette colonne a été modifiée depuis la lecture en base.
        if (! $bibliotheque->exists || $bibliotheque->isDirty('url_actuelle')) {
            $bibliotheque->forceFill(['etat' => EtatBibliotheque::Inconnu, 'echecs_consecutifs' => 0]);
        }
        $bibliotheque->save(); // INSERT si la ligne est nouvelle, UPDATE sinon

        return true;
    }

    /**
     * « en_ligne » de l'annuaire = annoncé depuis moins de 15 minutes : on garde la date, et on refait le calcul
     * nous-mêmes (Bibliotheque::estInterrogeable). Date absente ou illisible : « en_ligne » seul vaut maintenant.
     *
     * @param  array<mixed>  $pair
     */
    private function derniereAnnonce(array $pair): ?CarbonInterface
    {
        $annonce = $pair['derniere_annonce_le'] ?? null;
        // Carbon::parse lit une date écrite en texte ; si elle est illisible, rescue renvoie null.
        $date = is_string($annonce) ? rescue(fn () => Carbon::parse($annonce), report: false) : null;

        return $date ?? (($pair['en_ligne'] ?? false) === true ? now() : null);
    }
}
