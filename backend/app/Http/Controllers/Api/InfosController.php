<?php

namespace App\Http\Controllers\Api;

use App\Babel\Contrat;
use App\Babel\IdentiteLocale;
use App\Babel\Validateur;
use App\Http\Controllers\Controller;
use App\Http\Resources\IdentiteResource;
use App\Models\Reglage;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/app/infos : ce que le front Angular lit au démarrage. */
class InfosController extends Controller
{
    /**
     * Tout ce dont l'application web a besoin au démarrage (V19, V20, A8) : l'identité, l'état des inscriptions,
     * les constantes du moteur (pour voisine, F6), les limites que le serveur applique (pour contrôler les saisies
     * avant l'envoi) et le temps réel.
     *
     * Chaque nombre vient de sa source (Moteur, Contrat, config) : l'application web et le serveur ne peuvent pas
     * se contredire, puisqu'ils lisent la même valeur.
     */
    public function __invoke(Request $request, IdentiteLocale $identite): JsonResponse
    {
        return response()->json([
            // Les champs de l'identité (identifiant, nom…), recopiés au début de la réponse.
            ...(new IdentiteResource($identite->lire()))->toArray($request),
            'inscriptions_ouvertes' => Reglage::inscriptionsOuvertes(), // réglage modifiable dans le back-office
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                // Le dernier hexagone n'a qu'une page : voisine (F6) s'en sert pour ERR_LIBRARY_LIMIT. Calculé en GMP.
                'dernier_hexagone' => Validateur::dernierHexagone(),
            ],
            'limites' => [
                'taille_lot_max' => Contrat::TAILLE_LOT_MAX,
                'annotation_max' => Contrat::ANNOTATION_MAX,
                'motif_signalement_max' => Contrat::MOTIF_SIGNALEMENT_MAX,
                'nom_collection_max' => Contrat::NOM_COLLECTION_MAX,
                'description_collection_max' => Contrat::DESCRIPTION_COLLECTION_MAX,
                'pseudo_max' => Contrat::PSEUDO_MAX,
                'mot_de_passe_min' => Contrat::MOT_DE_PASSE_MIN,
                'duree_lien_visiteur_jours' => (int) config('bibliotheque.jours_avant_expiration_lien_visiteur'),
                'import_max_octets' => Contrat::IMPORT_MAX_OCTETS,
            ],
            'reseau' => ['delai_pair_ms' => Contrat::DELAI_PAIR_MS],
            'temps_reel' => $this->tempsReel(),
        ]);
    }

    /**
     * Les paramètres de connexion à Reverb (protocole Pusher), lus dans config/broadcasting.php : ce sont ceux que
     * Laravel utilise pour publier, donc l'application web se branche forcément au même serveur.
     *
     * Seule la clé publique de l'application Reverb part : jamais REVERB_APP_SECRET, qui signe les publications.
     * Sans Reverb (BROADCAST_CONNECTION=log ou null, comme dans les tests), null : l'application web interroge
     * GET /app/recherches-reseau/{identifiant}, comme le prévoit le contrat.
     *
     * @return array{protocole: string, cle: string, hote: string, port: int, tls: bool}|null
     */
    private function tempsReel(): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        // La configuration de la connexion « reverb » (un tableau, lu dans config/broadcasting.php).
        $reverb = config('broadcasting.connections.reverb');
        $scheme = $reverb['options']['scheme'] ?? 'https';

        return [
            'protocole' => 'pusher',
            'cle' => (string) $reverb['key'],
            'hote' => (string) $reverb['options']['host'],
            'port' => (int) $reverb['options']['port'],
            'tls' => $scheme === 'https', // connexion chiffrée (wss://) si le serveur est en https
        ];
    }
}
