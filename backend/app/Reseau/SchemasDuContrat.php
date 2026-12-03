<?php

namespace App\Reseau;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Cache;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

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
 */
#[Singleton]
final class SchemasDuContrat
{
    /** L'adresse (inventée, jamais appelée) sous laquelle le validateur range les schémas du contrat. */
    private const RACINE = 'https://contrat.babel/v1';

    private ?Validator $validateur = null;

    /** Vrai si $donnees (JSON décodé en objets, json_decode sans « true ») respecte le schéma nommé, par exemple « Page ». */
    public function respecte(mixed $donnees, string $schema): bool
    {
        return $this->validateur()->validate($donnees, self::RACINE.'#/components/schemas/'.$schema)->isValid();
    }

    private function validateur(): Validator
    {
        if ($this->validateur !== null) {
            return $this->validateur;
        }

        $fichier = (string) config('bibliotheque.fichier_contrat');
        $composants = Cache::rememberForever(
            'contrat:composants:'.hash('xxh128', $fichier.'|'.filemtime($fichier)), // une clé de cache, pas une empreinte de sécurité
            fn (): string => (string) json_encode(Yaml::parseFile($fichier, Yaml::PARSE_OBJECT_FOR_MAP)->components),
        );

        $this->validateur = new Validator;
        $this->validateur->resolver()?->registerRaw((object) ['components' => json_decode($composants)], self::RACINE);

        return $this->validateur;
    }
}
