<?php

namespace App\Reseau;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Cache;
use Opis\JsonSchema\Validator;       // bibliothèque qui vérifie qu'une donnée respecte un schéma JSON Schema
use Symfony\Component\Yaml\Yaml;     // lit les fichiers YAML (le contrat est écrit en YAML)

/**
 * Vérifie qu'une réponse d'un pair respecte le contrat d'API commun AVANT qu'on s'en serve.
 *
 * Un pair peut être mal codé, ou ne pas être une bibliothèque du tout : on ne recopie jamais sa réponse sans la
 * comparer au schéma du contrat (« vérifiée contre le contrat », GET /app/bibliotheques/{identifiant}/collections).
 * Une réponse hors contrat compte comme un échec du pair (ResultatPair : « éteint, trop lent ou hors contrat »).
 *
 * C'est le fichier de l'enseignant (docs/contrat/openapi.yaml) qui décide, avec le même validateur JSON Schema que
 * les tests : OpenAPI 3.1 décrit ses schémas en JSON Schema. Lire le YAML prend environ 40 ms ; les composants
 * sont donc gardés en cache, en JSON (1 ms à relire), et relus si le fichier change.
 *
 * #[Singleton] : le conteneur ne fabrique qu'un validateur par requête (ou par tâche de fond), pas un par appel.
 *
 * Exemple : $schemas->respecte($corps, 'Identite') renvoie true si la réponse d'un pair à GET /identite a bien
 * tous les champs du schéma « Identite », avec les bons types.
 */
#[Singleton]
final class SchemasDuContrat
{
    /** L'adresse (inventée, jamais appelée) sous laquelle le validateur range les schémas du contrat. */
    private const RACINE = 'https://contrat.babel/v1';

    // Le validateur, préparé au premier usage puis réutilisé (null tant qu'il n'est pas prêt).
    private ?Validator $validateur = null;

    /** Vrai si $donnees (JSON décodé en objets, json_decode sans « true ») respecte le schéma nommé, par exemple « Page ». */
    public function respecte(mixed $donnees, string $schema): bool
    {
        // On désigne le schéma par son chemin dans le contrat : #/components/schemas/Page, par exemple.
        return $this->validateur()->validate($donnees, self::RACINE.'#/components/schemas/'.$schema)->isValid();
    }

    /** Prépare le validateur une seule fois (chargement « paresseux » : seulement quand on en a besoin). */
    private function validateur(): Validator
    {
        if ($this->validateur !== null) {
            return $this->validateur;
        }

        $fichier = (string) config('bibliotheque.fichier_contrat');
        // Cache::rememberForever(clé, fonction) : renvoie la valeur en cache ; si elle n'y est pas, appelle la
        // fonction, range le résultat et le renvoie. La clé change quand le fichier change (date de modification).
        $composants = Cache::rememberForever(
            'contrat:composants:'.hash('xxh128', $fichier.'|'.filemtime($fichier)), // une clé de cache, pas une empreinte de sécurité
            fn (): string => (string) json_encode(Yaml::parseFile($fichier, Yaml::PARSE_OBJECT_FOR_MAP)->components),
        );

        // On donne au validateur tous les schémas du contrat, rangés sous l'adresse RACINE.
        $this->validateur = new Validator;
        $this->validateur->resolver()?->registerRaw((object) ['components' => json_decode($composants)], self::RACINE);

        return $this->validateur;
    }
}
