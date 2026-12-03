<?php

namespace App\Babel;

use Babel\Moteur\Moteur;

/**
 * F5 : valider(adresse). Dit si une adresse est bien écrite et existe, sans jamais la corriger.
 *
 * Forme : <hexagone>-w<mur>-s<étagère>-v<volume>:<page> ; sans « :<page> », c'est un livre.
 * Une seule écriture valide par page (pas de zéro devant, pas de majuscule, pas d'espace) :
 * deux marque-pages sur la même page ont ainsi exactement la même adresse.
 * Référence : docs/cahier-des-charges.md, livrable 2, F5.
 *
 * Pas de moteur ni de clé : c'est du calcul sur la chaîne. Les erreurs ont la même forme que celles
 * du moteur (code, champ, message), au plus une par partie, dans l'ordre hexagone, mur, etagere, volume, page.
 *
 * Exemples :
 * - « 0-w1-s1-v1:1 » : valide, niveau « page » (la toute première page) ;
 * - « 0-w1-s1-v1 » : valide pour valider() (un livre), refusée par validerPage() (il manque la page) ;
 * - « 0-w5-s1-v01:1 » : deux erreurs d'un coup : mur 5 hors limites, volume avec un zéro devant.
 */
final class Validateur
{
    /**
     * Découpage : hexagone, mur et étagère sans tiret ; le volume va jusqu'au « : » ; la page est tout le reste.
     * \A et \z plutôt que ^ et $ : en PHP, $ accepte un saut de ligne final, et « 0-w1-s1-v1:1\n » passerait.
     * s : le point accepte aussi les sauts de ligne (ils seront refusés ensuite, sur le bon champ).
     *
     * Lecture du motif pour un débutant : ([^-]*) = « n'importe quels caractères sauf un tiret », gardés
     * comme une partie ; (?::(.*))? = « éventuellement, un deux-points suivi du reste » (la page).
     */
    private const FORME = '/\A([^-]*)-w([^-]*)-s([^-]*)-v([^:]*)(?::(.*))?\z/s';

    // Les trois codes d'erreur du contrat qu'on peut renvoyer ici.
    private const SYNTAXE = 'ERR_INVALID_ADDRESS_SYNTAX';   // mal écrite

    private const CARACTERES = 'ERR_INVALID_HEX_CHARS';     // hexagone avec des caractères interdits

    private const HORS_LIMITES = 'ERR_OUT_OF_BOUNDS';       // bien écrite, mais n'existe pas (404)

    /** Accepte une adresse de page ou de livre. */
    public function valider(string $adresse): ResultatValidation
    {
        // « pageObligatoire: false » : argument nommé, plus lisible qu'un « false » seul.
        return $this->analyser($adresse, pageObligatoire: false);
    }

    /** Variante pour lire une page (F1) : une adresse de livre est refusée sur le champ page. */
    public function validerPage(string $adresse): ResultatValidation
    {
        return $this->analyser($adresse, pageObligatoire: true);
    }

    /**
     * Le dernier hexagone, en base 36. Il y a 29^3200 pages en tout, et chaque hexagone en contient
     * 4 × 5 × 32 × 410 = 262 400. Or 29^3200 = k × 262 400 + 1 : le dernier hexagone (numéro k) n'a qu'une page.
     * Le nombre fait 3 004 chiffres en base 36 : bien trop grand pour un entier PHP (64 bits), d'où GMP.
     * Calculé une seule fois par processus (variable statique).
     *
     * public static : on l'appelle sans objet, Validateur::dernierHexagone() (Hasard et les tests s'en servent).
     */
    public static function dernierHexagone(): string
    {
        static $dernier = null; // garde sa valeur d'un appel à l'autre

        // (29^3200 − 1) ÷ 262 400, division entière, puis écrit en base 36.
        return $dernier ??= gmp_strval(gmp_div_q(
            gmp_sub(gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE), 1),
            Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES,
        ), 36);
    }

    /** Le travail commun à valider() et validerPage(). */
    private function analyser(string $adresse, bool $pageObligatoire): ResultatValidation
    {
        // 1. La forme générale. preg_match range les morceaux trouvés dans $parties ;
        //    PREG_UNMATCHED_AS_NULL : une partie absente (la page d'un livre) vaut null au lieu de ''.
        if (preg_match(self::FORME, $adresse, $parties, PREG_UNMATCHED_AS_NULL) !== 1) {
            return $this->invalide([$this->erreur(self::SYNTAXE, 'adresse',
                'L\'adresse doit avoir la forme <hexagone>-w<mur>-s<étagère>-v<volume>:<page>.')]);
        }
        // $parties[0] est l'adresse entière (on l'ignore avec la virgule seule), puis viennent les 5 morceaux.
        [, $hexagone, $mur, $etagere, $volume, $page] = $parties;

        // 2. Chaque partie. Toutes les erreurs d'un coup, au plus une par partie.
        //    Chaque vérification renvoie une erreur ou null ; array_filter retire les null,
        //    array_values renumérote la liste à partir de 0.
        $erreurs = array_values(array_filter([
            $this->verifierHexagone($hexagone),
            $this->verifierNombre($mur, 'mur', 'Le mur', Moteur::MURS),
            $this->verifierNombre($etagere, 'etagere', 'L\'étagère', Moteur::ETAGERES),
            $this->verifierNombre($volume, 'volume', 'Le volume', Moteur::VOLUMES),
            // match (true) : la première condition vraie l'emporte.
            match (true) {
                $page !== null => $this->verifierNombre($page, 'page', 'La page', Moteur::PAGES),
                $pageObligatoire => $this->erreur(self::SYNTAXE, 'page', 'Il manque le numéro de page.'),
                default => null, // un livre : permis par valider(), pas par validerPage()
            },
        ]));
        if ($erreurs !== []) {
            return $this->invalide($erreurs);
        }

        // 3. Bien écrite, chaque partie dans ses limites : reste le dernier hexagone, qui n'a que w1-s1-v1:1.
        if ($hexagone === self::dernierHexagone() && [$mur, $etagere, $volume, $page ?? '1'] !== ['1', '1', '1', '1']) {
            return $this->invalide([$this->erreur(self::HORS_LIMITES, 'adresse',
                'Le dernier hexagone ne contient qu\'une page : w1-s1-v1:1.')]);
        }

        // Tout est bon : valide, de niveau « livre » (sans page) ou « page ».
        return new ResultatValidation(true, $page === null ? 'livre' : 'page', []);
    }

    /**
     * Vérifie l'hexagone, dans l'ordre : vide, caractères, zéro devant, trop grand.
     *
     * @return array{code: string, champ: string, message: string}|null
     */
    private function verifierHexagone(string $hexagone): ?array
    {
        if ($hexagone === '') {
            return $this->erreur(self::SYNTAXE, 'hexagone', 'L\'hexagone est vide.');
        }
        if (preg_match('/\A[0-9a-z]+\z/', $hexagone) !== 1) {
            return $this->erreur(self::CARACTERES, 'hexagone',
                'L\'hexagone s\'écrit en base 36 : chiffres et lettres minuscules seulement.');
        }
        // $hexagone[0] : le premier caractère du texte.
        if (strlen($hexagone) > 1 && $hexagone[0] === '0') {
            return $this->erreur(self::SYNTAXE, 'hexagone', 'L\'hexagone ne commence pas par un zéro.');
        }
        if ($this->auDelaDuDernier($hexagone)) {
            return $this->erreur(self::HORS_LIMITES, 'hexagone', 'Cet hexagone est au-delà du dernier de la bibliothèque.');
        }

        return null; // pas d'erreur
    }

    /**
     * Deux nombres en base 36 écrits sans zéro devant : le plus long est le plus grand ;
     * à longueur égale, l'ordre des caractères (0-9 puis a-z en ASCII) donne l'ordre des nombres.
     * Pas besoin de convertir 3 004 chiffres pour comparer.
     */
    private function auDelaDuDernier(string $hexagone): bool
    {
        $dernier = self::dernierHexagone();
        if (strlen($hexagone) !== strlen($dernier)) {
            return strlen($hexagone) > strlen($dernier); // couvre aussi la limite Moteur::LONGUEUR_MAX_HEXAGONE
        }

        // strcmp compare deux textes caractère par caractère : > 0 si le premier vient après le second.
        return strcmp($hexagone, $dernier) > 0;
    }

    /**
     * Vérifie un nombre (mur, étagère, volume ou page) : écriture, puis limites de 1 à $max.
     *
     * @return array{code: string, champ: string, message: string}|null
     */
    private function verifierNombre(string $valeur, string $champ, string $nom, int $max): ?array
    {
        // Chiffres ASCII seulement, sans zéro devant ni signe : « 04 », « +4 », « ４ » sont refusés.
        if (preg_match('/\A(0|[1-9][0-9]*)\z/', $valeur) !== 1) {
            // Entre guillemets doubles, PHP remplace $nom par sa valeur dans le texte.
            return $this->erreur(self::SYNTAXE, $champ, "$nom s'écrit en chiffres, sans zéro devant.");
        }
        // strlen d'abord : un nombre de 20 chiffres déborderait d'un entier PHP.
        if (strlen($valeur) > strlen((string) $max) || (int) $valeur < 1 || (int) $valeur > $max) {
            return $this->erreur(self::HORS_LIMITES, $champ, "$nom va de 1 à $max.");
        }

        return null;
    }

    /**
     * Message en français, qui ne recopie jamais l'entrée (rien à échapper côté affichage).
     *
     * @return array{code: string, champ: string, message: string}
     */
    private function erreur(string $code, string $champ, string $message): array
    {
        return ['code' => $code, 'champ' => $champ, 'message' => $message];
    }

    /**
     * Fabrique un résultat « invalide » avec ses erreurs.
     *
     * @param  list<array{code: string, champ: string, message: string}>  $erreurs
     */
    private function invalide(array $erreurs): ResultatValidation
    {
        return new ResultatValidation(false, null, $erreurs);
    }
}
