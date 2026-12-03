<?php

namespace App\Babel;

use App\Enums\PorteeRecherche;
use App\Exceptions\ErreurApi;
use App\Rules\DateHeure;
use Babel\Moteur\Moteur;

/**
 * Le format du fichier d'export, commun aux bibliothèques (schéma ExportCompte du contrat, M11 et M12).
 *
 * Le contrat demande de vérifier TOUT le fichier avant d'importer quoi que ce soit, champs en trop compris.
 * Pas avec les règles « marque_pages.*.adresse » de Laravel : elles créent une règle par élément, ce qui
 * devient très lent sur un fichier de 10 Mo. Ici, on parcourt le fichier une seule fois.
 *
 * Le schéma se lit comme le fichier : un tableau [nom => …] est un objet qui a exactement ces champs, un
 * tableau [[…]] est une liste, et un texte est le nom d'un type vérifié par typeRespecte().
 *
 * Exemple : 'marque_pages' => [[ 'adresse' => 'page', … ]] veut dire « marque_pages est une liste d'objets,
 * chacun avec un champ adresse qui doit être une adresse de page valide ».
 * Le parcours est récursif : parcourir() s'appelle lui-même pour chaque niveau du fichier.
 */
final class FormatExport
{
    public const VERSION = 'babel-export/v1';

    /** On s'arrête là : un fichier truqué pourrait produire des millions d'erreurs et saturer la mémoire. */
    private const ERREURS_MAX = 100;

    // Une page désignée : sa bibliothèque et son adresse. Réutilisé plus bas avec « ...self::PAGE ».
    private const PAGE = ['bibliotheque' => 'identifiant', 'adresse' => 'page'];

    // La description complète du fichier attendu.
    private const SCHEMA = [
        'format' => 'format',
        'exporte_le' => 'date',
        'bibliotheque' => 'identifiant',
        'profil' => ['pseudo' => 'texte non vide', 'email' => 'email', 'cree_le' => 'date'],
        'marque_pages' => [[...self::PAGE, 'titre' => 'texte ou null', 'cree_le' => 'date']],
        'collections' => [[
            'nom' => 'texte non vide',
            'description' => 'texte',
            'est_publique' => 'booléen',
            'pages' => [['position' => 'position', ...self::PAGE]],
            'cree_le' => 'date',
        ]],
        'annotations' => [[
            ...self::PAGE,
            'contenu' => 'annotation',
            'est_publique' => 'booléen',
            'cree_le' => 'date',
            'maj_le' => 'date',
        ]],
        'votes' => [[...self::PAGE, 'valeur' => 'vote', 'cree_le' => 'date']],
        'recherches' => [['texte' => 'texte', 'mode' => 'mode', 'portee' => 'portée', 'cree_le' => 'date']],
        'liens_courts' => [[
            'slug' => 'texte',
            'cible' => 'cible',
            'passage' => 'texte ou null',
            'visites' => 'entier positif',
            'expire_le' => 'date ou null',
            'cree_le' => 'date',
        ]],
    ];

    /** La cible d'un lien court a deux formes possibles, selon son type. */
    private const CIBLES = [
        'adresse' => ['type' => 'texte', 'bibliotheque' => 'identifiant', 'adresse' => 'page ou livre'],
        'collection' => ['type' => 'texte', 'collection' => 'entier positif'],
    ];

    /**
     * Les erreurs trouvées pendant le parcours (vidée à chaque vérification).
     *
     * @var list<array{code: string, champ: ?string, message: string}>
     */
    private array $erreurs = [];

    // F5, pour vérifier les adresses contenues dans le fichier.
    public function __construct(private readonly Validateur $validateur) {}

    /**
     * Ne renvoie rien si le fichier respecte le contrat ; sinon, lance toutes ses erreurs (422).
     *
     * @param  array<mixed>  $fichier
     */
    public function verifier(array $fichier): void
    {
        $this->erreurs = [];
        $this->parcourir($fichier, self::SCHEMA, ''); // '' : on part de la racine du fichier

        if ($this->erreurs !== []) {
            throw new ErreurApi($this->erreurs);
        }
    }

    /**
     * Vérifie une valeur du fichier contre la partie du schéma qui la décrit.
     * « string|array » : le schéma est soit un nom de type (texte), soit un tableau (objet ou liste).
     *
     * @param  string|array<mixed>  $schema
     */
    private function parcourir(mixed $valeur, string|array $schema, string $chemin): void
    {
        // Trop d'erreurs déjà : on arrête de chercher.
        if (count($this->erreurs) >= self::ERREURS_MAX) {
            return;
        }

        // Cas particulier : la cible d'un lien court. On regarde son type pour choisir le bon schéma.
        if ($schema === 'cible') {
            $type = is_array($valeur) ? ($valeur['type'] ?? null) : null;
            if (! is_string($type) || ! isset(self::CIBLES[$type])) {
                $this->refuser("$chemin.type", 'Le type de la cible doit être adresse ou collection.');

                return;
            }
            $schema = self::CIBLES[$type];
        }

        // Trois cas : un type simple, une liste, ou un objet.
        // « A || B » : si typeRespecte() renvoie false, on appelle refuser() (qui ajoute l'erreur).
        match (true) {
            is_string($schema) => $this->typeRespecte($valeur, $schema)
                || $this->refuser($chemin, "Valeur absente ou refusée (attendu : $schema)."),
            array_is_list($schema) => $this->parcourirListe($valeur, $schema[0], $chemin),
            default => $this->parcourirObjet($valeur, $schema, $chemin),
        };
    }

    /**
     * Une liste : chaque élément doit respecter le même schéma $element.
     *
     * @param  array<mixed>  $element
     */
    private function parcourirListe(mixed $valeur, array $element, string $chemin): void
    {
        // array_is_list : vrai si les clés sont 0, 1, 2… (une liste JSON, pas un objet).
        if (! is_array($valeur) || ! array_is_list($valeur)) {
            $this->refuser($chemin, 'Ce champ doit être une liste.');

            return;
        }

        foreach ($valeur as $i => $ligne) {
            // Le chemin devient par exemple « collections[2] » : il dira où est l'erreur.
            $this->parcourir($ligne, $element, "{$chemin}[$i]");
        }
    }

    /**
     * Un objet : il doit avoir exactement les champs du schéma, ni plus, ni moins.
     *
     * @param  array<mixed>  $champs
     */
    private function parcourirObjet(mixed $valeur, array $champs, string $chemin): void
    {
        if (! is_array($valeur)) {
            $this->refuser($chemin, 'Ce champ doit être un objet.');

            return;
        }

        // Chaque champ attendu doit être présent, et respecter son propre schéma.
        foreach ($champs as $nom => $schema) {
            $champ = $chemin === '' ? $nom : "$chemin.$nom"; // par exemple « profil.email »
            if (array_key_exists($nom, $valeur)) {
                $this->parcourir($valeur[$nom], $schema, $champ);
            } else {
                $this->refuser($champ, 'Ce champ est absent.');
            }
        }

        // Le nom du champ en trop n'est pas recopié : il vient du fichier, il peut contenir n'importe quoi.
        // array_diff_key : les clés de $valeur qui ne sont pas dans $champs.
        if (array_diff_key($valeur, $champs) !== []) {
            $this->refuser($chemin === '' ? null : $chemin, 'Il y a ici un champ que le contrat ne prévoit pas.');
        }
    }

    /**
     * Les types simples du schéma : chaque nom donne la vérification à faire.
     * « === » compare valeur ET type (1 === '1' est faux), contrairement à « == ».
     */
    private function typeRespecte(mixed $valeur, string $type): bool
    {
        return match ($type) {
            'format' => $valeur === self::VERSION,
            'identifiant' => is_string($valeur) && preg_match(Contrat::IDENTIFIANT, $valeur) === 1,
            'page' => is_string($valeur) && $this->validateur->validerPage($valeur)->valide,
            'page ou livre' => is_string($valeur) && $this->validateur->valider($valeur)->valide,
            'texte' => is_string($valeur),
            'texte ou null' => $valeur === null || is_string($valeur),
            'texte non vide' => is_string($valeur) && $valeur !== '',
            'annotation' => is_string($valeur) && $valeur !== '' && mb_strlen($valeur) <= Contrat::ANNOTATION_MAX,
            'email' => is_string($valeur) && filter_var($valeur, FILTER_VALIDATE_EMAIL) !== false,
            'date' => DateHeure::estValide($valeur),
            'date ou null' => $valeur === null || DateHeure::estValide($valeur),
            'booléen' => is_bool($valeur),
            'position' => is_int($valeur) && $valeur >= 1,
            'entier positif' => is_int($valeur) && $valeur >= 0,
            'vote' => $valeur === 1 || $valeur === -1,
            // in_array(…, true) : comparaison stricte, comme ===.
            'mode' => in_array($valeur, Moteur::MODES, true),
            // tryFrom renvoie la valeur de l'enum, ou null si le texte n'en est pas une.
            'portée' => is_string($valeur) && PorteeRecherche::tryFrom($valeur) !== null,
            default => false,
        };
    }

    /** Toujours vrai : s'utilise derrière un « || ». */
    private function refuser(?string $champ, string $message): bool
    {
        $this->erreurs[] = ['code' => 'ERR_INVALID_IMPORT', 'champ' => $champ, 'message' => $message];

        return true;
    }
}
