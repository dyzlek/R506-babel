<?php

namespace App\Babel;

use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

/**
 * Chercher un texte chez nous : normaliser (F3), puis chercher (F2). La même classe pour les deux portes
 * (POST /recherches pour les pairs, POST /app/recherches pour l'application web) : une phrase mène à la
 * même page, d'où que vienne la demande. Ce que chaque porte enregistre ou non ne se décide pas ici.
 *
 * Exemple : chercher(« Bonjour, Été ! », 'exact') normalise en « bonjour, ete » puis demande au moteur
 * l'adresse d'une page qui contient exactement ce texte.
 */
final class RechercheLocale
{
    // Deux outils injectés par Laravel (voir docs/lire-le-code.md, « Conteneur de services »).
    public function __construct(
        private readonly Normaliseur $normaliseur, // F3, notre code : met le texte dans les 29 symboles du moteur
        private readonly Moteur $moteur,           // F2, le moteur fourni : trouve l'adresse d'un texte
    ) {}

    /** Texte vide ou trop long une fois normalisé : le moteur lève l'erreur, bootstrap/app.php la traduit en 422. */
    public function chercher(string $texte, string $mode): ResultatRecherche
    {
        // En mode page, les espaces font partie de la page : on s'arrête à l'étape 3 de F3, sans les réduire.
        // « condition ? valeurSiVrai : valeurSiFaux » : le ternaire, un if/else qui renvoie une valeur.
        $normalise = $mode === 'page'
            ? $this->normaliseur->normaliserPage($texte)
            : $this->normaliseur->normaliser($texte);

        return new ResultatRecherche(
            bibliotheque: Bibliotheque::locale()->identifiant,
            texte: $normalise,
            mode: $mode,
            // Le moteur renvoie l'adresse ; s'il refuse le texte, il lance une exception ErreurMoteur.
            adresse: $this->moteur->chercher($normalise, $mode),
        );
    }
}
