<?php

namespace App\Babel;

// « use » : on pourra écrire Bibliotheque et Moteur plus bas, au lieu de leur nom complet.
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur; // le moteur fourni par l'enseignant (paquet Composer but-mmi-beziers/babel-moteur)

/**
 * Fabrique l'identité de notre bibliothèque (B6). Le seul endroit qui sait d'où elle vient :
 * la ligne locale de la table BIBLIOTHEQUE (règle 22 : nom et description y sont, modifiés par l'admin, A8).
 * config/bibliotheque.php ne sert plus qu'à créer cette ligne la première fois.
 *
 * Qui l'appelle ? Le contrôleur de GET /api/v1/identite, et l'annonce à l'annuaire.
 */
final class IdentiteLocale
{
    /**
     * Le moteur est injecté par le conteneur, comme partout (jamais « new Moteur() »).
     *
     * Pour un débutant : on ne fabrique pas le moteur nous-mêmes. Laravel lit le type « Moteur » du paramètre
     * et nous en donne un, déjà configuré avec la clé BABEL_KEY. C'est l'injection de dépendances.
     * « private readonly » crée la propriété $this->moteur, utilisable seulement dans cette classe.
     */
    public function __construct(private readonly Moteur $moteur) {}

    /** Renvoie l'identité, prête à être mise en JSON. */
    public function lire(): Identite
    {
        // La ligne « locale » de la table bibliotheques, c'est-à-dire nous (les autres lignes sont les pairs).
        $ici = Bibliotheque::locale();

        // « identifiant: … » : on nomme chaque argument (arguments nommés), c'est plus lisible qu'un ordre à retenir.
        return new Identite(
            identifiant: $ici->identifiant,
            nom: $ici->nom,
            description: $ici->description ?? '', // le contrat veut une chaîne vide, pas null (« ?? » : sinon '')
            // F8 : 64 caractères hexadécimaux. Calculée par le moteur à chaque fois, jamais recopiée :
            // c'est la vraie clé en service qui compte, pas ce qu'on aurait noté en base.
            empreinte: $this->moteur->empreinte(),
            // L'adresse de notre application web dépend du serveur où on l'installe : c'est de la configuration.
            applicationWeb: config('bibliotheque.application_web'),
        );
    }
}
