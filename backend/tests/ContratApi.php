<?php

namespace Tests;

use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\Yaml\Yaml;

/**
 * Compare les réponses de nos tests au contrat d'API commun (docs/contrat/openapi.yaml).
 *
 * TestCase::call() passe ici chaque requête des tests. Pour une route du contrat, on vérifie le statut, les
 * en-têtes imposés et le corps : un champ oublié, en trop, mal nommé ou du mauvais type fait échouer le test,
 * même s'il regardait autre chose. C'est le fichier de l'enseignant qui décide, pas une copie de ses règles.
 *
 * OpenAPI 3.1 décrit les réponses en JSON Schema (2020-12) : un validateur JSON Schema suffit.
 */
final class ContratApi
{
    private const FICHIER = __DIR__.'/../../docs/contrat/openapi.yaml';

    /** L'adresse (inventée, jamais appelée) sous laquelle le validateur connaît nos schémas. */
    private const RACINE = 'https://contrat.test/v1';

    private static ?self $instance = null;

    private readonly object $document;

    private readonly Validator $validateur;

    private function __construct()
    {
        $this->document = Yaml::parseFile(self::FICHIER, Yaml::PARSE_OBJECT_FOR_MAP);
        $this->validateur = new Validator;
        $this->validateur->setMaxErrors(5);

        // Un seul document pour le validateur : les composants du contrat, que les schémas citent avec
        // « #/components/… », et à côté le schéma de chaque réponse. Lui donner un schéma par réponse, chacun
        // avec sa copie des composants, prenait près de 100 Mo : trop pour les 128 Mo habituels de PHP.
        $reponses = [];
        foreach ($this->operations() as $nom => $operation) {
            foreach ($operation->responses as $statut => $reponse) {
                $reponses[$this->cle($nom, (int) $statut)] = $this->schemaDe($this->suivre($reponse));
            }
        }
        $this->validateur->resolver()?->registerRaw(
            (object) ['components' => $this->document->components, 'reponses' => (object) array_filter($reponses)],
            self::RACINE,
        );
    }

    /** Lu une seule fois pour toute la suite de tests : le fichier fait plus de 4 000 lignes. */
    public static function lire(): self
    {
        return self::$instance ??= new self;
    }

    /**
     * Toutes les opérations du contrat, par exemple « GET /pages/{adresse} ».
     *
     * @return array<string, object>
     */
    public function operations(): array
    {
        $operations = [];
        foreach ($this->document->paths as $chemin => $methodes) {
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $methode) {
                if (isset($methodes->$methode)) {
                    $operations[strtoupper($methode).' '.$chemin] = $methodes->$methode;
                }
            }
        }

        return $operations;
    }

    public function verifier(string $methode, string $uri, TestResponse $reponse): void
    {
        $nom = $this->operationDe($methode, $uri);
        $statut = $reponse->getStatusCode();

        // Hors du contrat (pages Blade, route inventée pour un test), ou panne : un 500 n'y est jamais décrit.
        if ($nom === null || $statut === 500) {
            return;
        }

        $attendue = $this->operations()[$nom]->responses->{$statut} ?? null;
        Assert::assertNotNull($attendue, "$nom : le contrat ne prévoit pas le statut $statut. Reçu : ".$reponse->getContent());
        $attendue = $this->suivre($attendue);

        $this->verifierLesEntetes("$nom ($statut)", $attendue, $reponse);

        if ($this->schemaDe($attendue) === null) {
            Assert::assertSame('', (string) $reponse->getContent(), "$nom ($statut) : le contrat ne prévoit pas de corps.");

            return;
        }

        $resultat = $this->validateur->validate(
            json_decode((string) $reponse->getContent()),
            self::RACINE.'#/reponses/'.$this->cle($nom, $statut),
        );

        // En cas d'écart, le message dit lequel : quel champ, et ce que le contrat attendait.
        $ecarts = $resultat->isValid() ? '' : json_encode(
            (new ErrorFormatter)->format($resultat->error()),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        Assert::assertTrue($resultat->isValid(), "$nom ($statut) : la réponse s'écarte du contrat.\n$ecarts");
    }

    /** Le schéma du corps JSON d'une réponse du contrat, ou null si elle n'a pas de corps. */
    private function schemaDe(object $reponse): ?object
    {
        return $reponse->content->{'application/json'}->schema ?? null;
    }

    /** Le nom d'un schéma, court et sans « / » ni accolades : il doit tenir dans une adresse. */
    private function cle(string $operation, int $statut): string
    {
        return md5("$operation $statut");
    }

    /** Un en-tête obligatoire, ou à valeur fixe (« const »), doit être là, avec cette valeur. */
    private function verifierLesEntetes(string $nom, object $attendue, TestResponse $reponse): void
    {
        foreach ($attendue->headers ?? [] as $entete => $description) {
            $description = $this->suivre($description);
            $valeurFixe = $description->schema->const ?? null;

            if (($description->required ?? false) || $valeurFixe !== null) {
                Assert::assertTrue($reponse->headers->has($entete), "$nom : l'en-tête $entete manque.");
            }
            if ($valeurFixe !== null) {
                // « contient » : Symfony ajoute toujours « private » derrière « no-store ».
                Assert::assertStringContainsString($valeurFixe, (string) $reponse->headers->get($entete), "$nom : en-tête $entete.");
            }
        }
    }

    /** « GET /pages/{adresse} » pour GET /api/v1/pages/0-w1-s1-v1:1, ou null si le contrat n'a pas cette route. */
    private function operationDe(string $methode, string $uri): ?string
    {
        if (preg_match('#(?:^|/)api/v1(/[^?\#]*)#', $uri, $m) !== 1) {
            return null;
        }

        $candidates = [];
        foreach (array_keys($this->operations()) as $nom) {
            [$verbe, $chemin] = explode(' ', $nom, 2);
            $motif = '#\A'.preg_replace('/\\\{[a-z]+\\\}/', '[^/]+', preg_quote($chemin, '#')).'\z#';
            if ($verbe === strtoupper($methode) && preg_match($motif, $m[1]) === 1) {
                $candidates[] = $nom;
            }
        }

        // Le moins de paramètres d'abord : un chemin exact l'emporte sur un chemin avec {…}.
        usort($candidates, fn (string $a, string $b) => substr_count($a, '{') <=> substr_count($b, '{'));

        return $candidates[0] ?? null;
    }

    /** Suit un « $ref » du contrat, par exemple #/components/responses/NonConnecte. */
    private function suivre(object $noeud): object
    {
        while (isset($noeud->{'$ref'})) {
            $cible = $this->document;
            foreach (explode('/', substr($noeud->{'$ref'}, 2)) as $cle) {
                $cible = $cible->$cle;
            }
            $noeud = $cible;
        }

        return $noeud;
    }
}
