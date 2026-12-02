<?php

namespace App\Babel;

/**
 * Les nombres fixés par le contrat d'API commun (docs/contrat/openapi.yaml), au même endroit.
 *
 * Les FormRequest les appliquent et GET /app/infos les publie : l'application web et le serveur ne peuvent
 * pas se contredire. Ce ne sont pas des réglages : les changer, c'est sortir du contrat. Ce que chaque
 * bibliothèque choisit (durée d'un lien de visiteur, quotas…) est dans config/bibliotheque.php ou REGLAGE.
 */
final class Contrat
{
    /** Version du contrat que nous respectons, publiée avec l'identité (B6). */
    public const VERSION = '1.1.0';

    /** IdentifiantBibliotheque : 2 à 32 caractères, minuscules, chiffres et tirets. */
    public const IDENTIFIANT = '/\A[a-z0-9][a-z0-9-]{1,31}\z/';

    public const TAILLE_LOT = 20;

    public const TAILLE_LOT_MAX = 50;

    public const PSEUDO_MAX = 30;

    public const MOT_DE_PASSE_MIN = 8;

    public const TITRE_MARQUE_PAGE_MAX = 100;

    public const NOM_COLLECTION_MAX = 100;

    public const DESCRIPTION_COLLECTION_MAX = 1000;

    /** Règle 9 du cahier des charges. */
    public const ANNOTATION_MAX = 2000;

    public const MOTIF_SIGNALEMENT_MAX = 500;

    public const MOTIF_TEXTE_BANNI_MAX = 500;

    public const NOM_BIBLIOTHEQUE_MAX = 100;

    public const DESCRIPTION_BIBLIOTHEQUE_MAX = 1000;

    /** 10 Mo. */
    public const IMPORT_MAX_OCTETS = 10_485_760;

    /** A10 : chaque bibliothèque choisit son quota, mais accepte au moins 60 requêtes par minute et par IP. */
    public const QUOTA_MIN_PAR_MINUTE = 60;
}
