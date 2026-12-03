<?php

namespace App\Babel;

/**
 * Les nombres fixés par le contrat d'API commun (docs/contrat/openapi.yaml), au même endroit.
 *
 * Les FormRequest les appliquent et GET /app/infos les publie : l'application web et le serveur ne peuvent
 * pas se contredire. Ce ne sont pas des réglages : les changer, c'est sortir du contrat. Ce que chaque
 * bibliothèque choisit (durée d'un lien de visiteur, quotas…) est dans config/bibliotheque.php ou REGLAGE.
 *
 * Pour un débutant : une constante (« const ») est une valeur fixe avec un nom. On l'utilise ainsi :
 * Contrat::PSEUDO_MAX vaut 30. Écrire le nom plutôt que « 30 » partout évite les oublis quand on relit,
 * et dit pourquoi ce nombre est là.
 */
final class Contrat
{
    /** Version du contrat que nous respectons, publiée avec l'identité (B6). */
    public const VERSION = '1.1.0';

    /* ---------- Formats ----------
     * Des expressions régulières : \A = début du texte, \z = fin du texte, [a-z0-9] = une lettre minuscule
     * ou un chiffre, {1,31} = de 1 à 31 fois. On utilise \A et \z plutôt que ^ et $ parce que $ accepte un
     * saut de ligne final.
     */

    /** IdentifiantBibliotheque : 2 à 32 caractères, minuscules, chiffres et tirets. */
    public const IDENTIFIANT = '/\A[a-z0-9][a-z0-9-]{1,31}\z/';

    /** IdentifiantRecherche : un UUID v4 tiré par l'application web. */
    public const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    /* ---------- Listes : 20 éléments par lot, 50 au plus ---------- */

    // Une liste est renvoyée par « lots » (pages de résultats) : 20 éléments par défaut, 50 si on le demande.
    public const TAILLE_LOT = 20;

    public const TAILLE_LOT_MAX = 50;

    /** POST /lectures : de 1 à 50 adresses par appel. */
    public const LECTURES_MAX = 50;

    /* ---------- Comptes ---------- */

    public const PSEUDO_MAX = 30;

    public const MOT_DE_PASSE_MIN = 8;

    /** 10 Mo. (Le « _ » dans 10_485_760 sert juste à lire le nombre plus facilement : 10 485 760 octets.) */
    public const IMPORT_MAX_OCTETS = 10_485_760;

    /* ---------- Longueur de ce que publient les membres et l'administrateur ---------- */

    public const TITRE_MARQUE_PAGE_MAX = 100;

    public const NOM_COLLECTION_MAX = 100;

    public const DESCRIPTION_COLLECTION_MAX = 1000;

    /** Règle 9 du cahier des charges. */
    public const ANNOTATION_MAX = 2000;

    public const MOTIF_SIGNALEMENT_MAX = 500;

    public const MOTIF_TEXTE_BANNI_MAX = 500;

    public const NOM_BIBLIOTHEQUE_MAX = 100;

    public const DESCRIPTION_BIBLIOTHEQUE_MAX = 1000;

    /* ---------- Réseau ---------- */

    /** A10 : chaque bibliothèque choisit son quota, mais accepte au moins 60 requêtes par minute et par IP. */
    public const QUOTA_MIN_PAR_MINUTE = 60;

    /** Règle commune 5 (x-babel-delai-max-ms) : un pair a 2 secondes pour répondre, sinon c'est un échec. */
    public const DELAI_PAIR_MS = 2000;

    /** Livrable 4, choix 8 : un pair passe hors ligne au 3e échec de suite, jusqu'au prochain contrôle réussi. */
    public const ECHECS_AVANT_HORS_LIGNE = 3;

    /** Annuaire : un pair est en ligne s'il s'est annoncé depuis moins de 15 minutes. */
    public const ANNONCE_VALABLE_MINUTES = 15;

    /** L'état d'une recherche réseau reste lisible au moins 10 minutes (on le garde un peu plus). */
    public const RECHERCHE_RESEAU_MINUTES = 15;
}
