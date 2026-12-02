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
 */
final class FormatExport
{
    public const VERSION = 'babel-export/v1';

    /** On s'arrête là : un fichier truqué pourrait produire des millions d'erreurs et saturer la mémoire. */
    private const ERREURS_MAX = 100;

    private const PAGE = ['bibliotheque' => 'identifiant', 'adresse' => 'page'];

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

    /** @var list<array{code: string, champ: ?string, message: string}> */
    private array $erreurs = [];

    public function __construct(private readonly Validateur $validateur) {}

    /**
     * Ne renvoie rien si le fichier respecte le contrat ; sinon, lance toutes ses erreurs (422).
     *
     * @param  array<mixed>  $fichier
     */
    public function verifier(array $fichier): void
    {
        $this->erreurs = [];
        $this->parcourir($fichier, self::SCHEMA, '');

        if ($this->erreurs !== []) {
            throw new ErreurApi($this->erreurs);
        }
    }

    /** @param  string|array<mixed>  $schema */
    private function parcourir(mixed $valeur, string|array $schema, string $chemin): void
    {
        if (count($this->erreurs) >= self::ERREURS_MAX) {
            return;
        }

        if ($schema === 'cible') {
            $type = is_array($valeur) ? ($valeur['type'] ?? null) : null;
            if (! is_string($type) || ! isset(self::CIBLES[$type])) {
                $this->refuser("$chemin.type", 'Le type de la cible doit être adresse ou collection.');

                return;
            }
            $schema = self::CIBLES[$type];
        }

        match (true) {
            is_string($schema) => $this->typeRespecte($valeur, $schema)
                || $this->refuser($chemin, "Valeur absente ou refusée (attendu : $schema)."),
            array_is_list($schema) => $this->parcourirListe($valeur, $schema[0], $chemin),
            default => $this->parcourirObjet($valeur, $schema, $chemin),
        };
    }

    /** @param  array<mixed>  $element */
    private function parcourirListe(mixed $valeur, array $element, string $chemin): void
    {
        if (! is_array($valeur) || ! array_is_list($valeur)) {
            $this->refuser($chemin, 'Ce champ doit être une liste.');

            return;
        }

        foreach ($valeur as $i => $ligne) {
            $this->parcourir($ligne, $element, "{$chemin}[$i]");
        }
    }

    /** @param  array<mixed>  $champs */
    private function parcourirObjet(mixed $valeur, array $champs, string $chemin): void
    {
        if (! is_array($valeur)) {
            $this->refuser($chemin, 'Ce champ doit être un objet.');

            return;
        }

        foreach ($champs as $nom => $schema) {
            $champ = $chemin === '' ? $nom : "$chemin.$nom";
            if (array_key_exists($nom, $valeur)) {
                $this->parcourir($valeur[$nom], $schema, $champ);
            } else {
                $this->refuser($champ, 'Ce champ est absent.');
            }
        }

        // Le nom du champ en trop n'est pas recopié : il vient du fichier, il peut contenir n'importe quoi.
        if (array_diff_key($valeur, $champs) !== []) {
            $this->refuser($chemin === '' ? null : $chemin, 'Il y a ici un champ que le contrat ne prévoit pas.');
        }
    }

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
            'mode' => in_array($valeur, Moteur::MODES, true),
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
