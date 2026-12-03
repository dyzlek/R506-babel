<?php

namespace App\Babel;

use Babel\Moteur\Moteur;
use GMP; // le type des grands nombres de l'extension GMP (entiers de taille illimitée)

/**
 * F7 : auHasard(). Tire une adresse de page valide, chaque page ayant la même chance de sortir.
 * Référence : docs/cahier-des-charges.md, livrable 2, F7.
 *
 * Le piège : il y a 29^3200 pages, un nombre de 15 546 bits. Un entier PHP (64 bits) ne toucherait que
 * les tout premiers hexagones, alors que 79 % des pages sont dans un hexagone au nom de 3 004 chiffres.
 * Donc : on tire un numéro de page entre 0 et 29^3200 − 1 avec GMP, puis on le découpe en adresse.
 *
 * Les fonctions gmp_… font les calculs habituels sur ces grands nombres : gmp_pow (puissance), gmp_sub
 * (soustraction), gmp_div_q (division entière), gmp_div_qr (quotient et reste), gmp_cmp (comparaison),
 * gmp_strval (écrire le nombre dans une base), gmp_intval (le convertir en entier PHP quand il est petit).
 */
final class Hasard
{
    /** Le point d'entrée : une adresse de page tirée au hasard, par exemple « 3k9…z-w2-s4-v17:203 ». */
    public function auHasard(): string
    {
        return $this->adresseDuNumero($this->numeroAuHasard());
    }

    /**
     * Numéro de page uniforme dans [0, N[, N = 29^3200.
     *
     * random_bytes : le générateur cryptographique du système, sans graine à fournir ni à deviner
     * (gmp_random_range, lui, s'appuie sur une graine). On tire juste assez de bits pour écrire N − 1 ;
     * si le nombre obtenu dépasse, on recommence (« tirage avec rejet »). Garder seulement ceux qui
     * tombent dans [0, N[ laisse chacun aussi probable que les autres. Plus d'une chance sur deux de
     * réussir à chaque essai : en moyenne moins de deux essais.
     *
     * Pourquoi pas « nombre % N » ? Le modulo favoriserait les petits numéros (biais de modulo).
     */
    private function numeroAuHasard(): GMP
    {
        $total = self::nombreDePages();
        // Le nombre de bits de N − 1 : on l'écrit en base 2 et on compte les chiffres.
        $bits = strlen(gmp_strval(gmp_sub($total, 1), 2)); // 15 546
        // Le nombre d'octets qu'il faut tirer (8 bits par octet, arrondi au-dessus).
        $octets = max(1, intdiv($bits + 7, 8)); // random_bytes exige au moins 1 octet

        // Boucle do … while : on tire au moins une fois, et on recommence tant que le numéro est trop grand.
        do {
            // On jette les bits de trop au début pour ne garder que $bits bits.
            // gmp_import transforme les octets aléatoires en grand nombre ; diviser par 2^k retire k bits.
            $numero = gmp_div_q(gmp_import(random_bytes($octets)), gmp_pow(2, $octets * 8 - $bits));
        } while (gmp_cmp($numero, $total) >= 0); // gmp_cmp >= 0 : « $numero est supérieur ou égal à $total »

        return $numero;
    }

    /**
     * Découpe un numéro de page en adresse, dans l'ordre de lecture : la page varie le plus vite,
     * puis le volume, l'étagère, le mur et enfin l'hexagone (après la page 410 vient la page 1
     * du volume suivant). Le numéro 0 est 0-w1-s1-v1:1 ; le dernier est la page unique du dernier hexagone.
     *
     * C'est comme écrire un nombre de secondes en heures, minutes et secondes : on divise successivement,
     * et chaque reste donne une partie de l'adresse.
     */
    public function adresseDuNumero(GMP $numero): string
    {
        // gmp_div_qr renvoie [quotient, reste]. « [$a, $b] = … » range les deux valeurs dans deux variables.
        [$numero, $page] = gmp_div_qr($numero, Moteur::PAGES);       // 410 pages par volume
        [$numero, $volume] = gmp_div_qr($numero, Moteur::VOLUMES);   // 32 volumes par étagère
        [$numero, $etagere] = gmp_div_qr($numero, Moteur::ETAGERES); // 5 étagères par mur
        [$hexagone, $mur] = gmp_div_qr($numero, Moteur::MURS);       // 4 murs par hexagone ; il reste l'hexagone

        // sprintf remplit un modèle : %s = un texte, %d = un nombre entier.
        // Les restes commencent à 0, les adresses à 1 : d'où les « + 1 ».
        return sprintf('%s-w%d-s%d-v%d:%d',
            gmp_strval($hexagone, 36), // base 36 en minuscules, sans zéro devant : la seule écriture valide
            gmp_intval($mur) + 1, gmp_intval($etagere) + 1, gmp_intval($volume) + 1, gmp_intval($page) + 1,
        );
    }

    /** 29^3200, calculé une seule fois par processus. */
    private static function nombreDePages(): GMP
    {
        // Une variable « static » dans une fonction garde sa valeur d'un appel à l'autre.
        static $total = null;

        // « ??= » : si $total est null, on le calcule et on le range ; sinon on renvoie la valeur gardée.
        // 29 = nombre de symboles de l'alphabet ; 3 200 = nombre de caractères d'une page.
        return $total ??= gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE);
    }
}
