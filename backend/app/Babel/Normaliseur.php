<?php

namespace App\Babel;

use Babel\Moteur\Moteur;
use Normalizer; // classe de l'extension PHP « intl » : sait séparer une lettre de son accent

/**
 * F3 : normaliser(texte). Convertit n'importe quelle chaîne en texte écrit avec les 29 symboles du moteur.
 *
 * La règle fait partie du contrat commun : les dix bibliothèques doivent donner le même résultat,
 * sinon une même phrase ne mène pas à la même adresse sur tout le réseau.
 * Référence : docs/cahier-des-charges.md, livrable 2, F3.
 *
 * Pas de dépendance : le conteneur de Laravel sait le fabriquer tout seul (autowiring),
 * il suffit de le demander en paramètre d'un contrôleur ou d'un constructeur.
 *
 * Exemple complet : « Œuvre  d'Été !\n » devient « oeuvre d ete » :
 *   minuscules → « œuvre  d'été !\n » ; sans accents → « oeuvre  d'ete !\n » ;
 *   hors alphabet → espace : « oeuvre  d ete    » ; espaces réduites et bords retirés → « oeuvre d ete ».
 */
final class Normaliseur
{
    /** Modes exact et bruit : les cinq étapes, c'est-à-dire celles du mode page, puis 4 et 5. */
    public function normaliser(string $texte): string
    {
        // Les étapes 1 à 3 sont communes avec le mode page : on les réutilise au lieu de les recopier.
        $texte = $this->normaliserPage($texte);

        // 4. Réduire les espaces qui se suivent à une seule.
        //    Le motif '/ {2,}/' est une expression régulière : « une espace, au moins 2 fois de suite ».
        $texte = $this->remplacer('/ {2,}/', ' ', $texte);

        // 5. Retirer les espaces du début et de la fin (après l'étape 3, il ne reste plus d'autre blanc).
        //    trim($texte, ' ') : on précise ' ' pour ne retirer que les espaces.
        return trim($texte, ' ');
    }

    /**
     * Mode page : seulement les étapes 1 à 3. Elles laissent intacte une page du moteur ;
     * réduire ou retirer des espaces en ferait un autre texte, donc une autre adresse.
     */
    public function normaliserPage(string $texte): string
    {
        // La fonction accepte tout : les octets qui ne forment pas de l'UTF-8 valide sont d'abord
        // remplacés par « ? », qui devient une espace à l'étape 3 (sinon preg_replace renverrait null).
        // (Les fonctions mb_… savent travailler sur des caractères UTF-8, qui peuvent faire plusieurs octets.)
        $texte = mb_scrub($texte, 'UTF-8');

        // 1. Minuscules (version Unicode : « É » devient « é », pas seulement A-Z).
        $texte = mb_strtolower($texte, 'UTF-8');

        // 2. Accents et cédille : la forme NFD sépare la lettre de son signe (« é » = « e » + accent),
        //    puis on retire les signes combinants (\p{Mn}). Les lettres liées sont développées à la main.
        //    Ce qui n'est pas un accent (ß, ø, ł…) n'est pas converti : l'étape 3 en fait une espace.
        //    « ?: $texte » : si normalize() échoue (il renvoie false), on garde le texte tel quel.
        $texte = Normalizer::normalize($texte, Normalizer::FORM_D) ?: $texte;
        //    '/\p{Mn}/u' : « tout signe combinant » (accent seul) ; le « u » final = travailler en UTF-8.
        $texte = $this->remplacer('/\p{Mn}/u', '', $texte);
        //    strtr remplace plusieurs textes d'un coup, d'après le tableau « avant => après ».
        $texte = strtr($texte, ['œ' => 'oe', 'æ' => 'ae']);

        // 3. Tout caractère hors alphabet devient une espace, saut de ligne compris.
        //    L'alphabet vient du moteur : une seule source de vérité, pas de copie à tenir à jour.
        //    Le motif construit vaut « [^abc…z ,.] » : « tout caractère qui n'est PAS dans la liste ».
        //    preg_quote protège les caractères qui ont un sens spécial dans une expression régulière (le point).
        return $this->remplacer('/[^'.preg_quote(Moteur::ALPHABET, '/').']/u', ' ', $texte);
    }

    /**
     * preg_replace renvoie null en cas d'erreur de PCRE. Ici, l'entrée est de l'UTF-8 valide (mb_scrub) et
     * les motifs sont fixes : null voudrait dire un motif cassé dans notre code. On le dit tout de suite
     * (erreur 500, dans les logs) plutôt que de renvoyer un texte faux en silence.
     *
     * private : cette petite aide ne sert qu'à l'intérieur de la classe.
     */
    private function remplacer(string $motif, string $par, string $texte): string
    {
        // « ?? throw … » : si le résultat est null, on lance une exception (une erreur qui arrête tout).
        return preg_replace($motif, $par, $texte)
            ?? throw new \LogicException('Motif de normalisation invalide : '.preg_last_error_msg());
    }
}
