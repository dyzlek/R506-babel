<?php

namespace App\Babel;

use App\Enums\EtatBibliotheque;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\User;
use Illuminate\Support\Facades\DB; // la façade de la base de données (ici pour les transactions)

/**
 * M12 · règle 20 : recréer, chez nous, ce qu'un fichier d'export apporte. Le fichier est déjà entièrement
 * vérifié (FormatExport, appelé par ImporterCompteRequest).
 *
 * Seuls les marque-pages, collections et annotations sont recréés ; le reste du fichier est informatif.
 * Collections et annotations arrivent PRIVÉES : le membre republie ce qu'il veut, et ce qu'il publie passe
 * par notre modération.
 *
 * Une adresse d'ailleurs garde sa bibliothèque et a_convertir = vrai. La conversion (lire la page chez son
 * origine, puis chercher(texte, 'page') ici) est faite plus tard, en tâche de fond (ConvertirAdressesImportees).
 */
final class ImportCompte
{
    /**
     * Le point d'entrée : recrée les données du fichier pour ce membre, et renvoie le bilan.
     *
     * @param  array<mixed>  $fichier
     * @return array{importes: array{marque_pages: int, collections: int, annotations: int}, fusionnes: int, a_convertir: int}
     */
    public function importer(User $membre, array $fichier): array
    {
        // Les trois lignes « @var » disent à PHPStan la forme exacte de chaque partie du fichier
        // (déjà garantie par FormatExport). Elles ne changent rien à l'exécution.
        /** @var list<array{bibliotheque: string, adresse: string, titre: ?string}> $marquePages */
        $marquePages = $fichier['marque_pages'];
        /** @var list<array{nom: string, description: string, pages: list<array{position: int, bibliotheque: string, adresse: string}>}> $collections */
        $collections = $fichier['collections'];
        /** @var list<array{bibliotheque: string, adresse: string, contenu: string}> $annotations */
        $annotations = $fichier['annotations'];

        // Une transaction : un import à moitié fait n'existe pas.
        // Toutes les écritures de la fonction sont validées ensemble à la fin ; si une erreur survient au
        // milieu, la base revient à son état d'avant (rollback). « use (…) » donne à la fonction accès à ces variables.
        return DB::transaction(function () use ($membre, $marquePages, $collections, $annotations): array {
            $importes = ['marque_pages' => 0, 'collections' => 0, 'annotations' => 0];
            $fusionnes = 0;
            $aConvertir = 0;

            // 1. Les marque-pages.
            foreach ($marquePages as $m) {
                $designee = $this->designer($m);
                // Règles 7 et 20 : déjà gardée, on la fusionne au lieu d'en créer une deuxième.
                if ($membre->marquePages()->where('adresse_id', $designee['adresse_id'])->exists()) {
                    $fusionnes++;

                    continue; // passe directement à l'élément suivant de la boucle
                }
                $membre->marquePages()->create([
                    ...$designee,
                    'titre' => $m['titre'] === null ? null : $this->couper($m['titre'], Contrat::TITRE_MARQUE_PAGE_MAX),
                ]);
                $importes['marque_pages']++;
                // (int) true = 1, (int) false = 0 : on compte les adresses à convertir.
                $aConvertir += (int) $designee['a_convertir'];
            }

            // 2. Les collections, toujours créées privées.
            foreach ($collections as $c) {
                $collection = $membre->collections()->create([
                    'nom' => $this->couper($c['nom'], Contrat::NOM_COLLECTION_MAX),
                    'description' => $this->couper($c['description'], Contrat::DESCRIPTION_COLLECTION_MAX),
                    'est_publique' => false,
                ]);
                // « position » donne l'ordre, pas la place dans le fichier ; ranger() renumérote ensuite 1..n.
                // collect(…) transforme le tableau en Collection Laravel, pour pouvoir le trier (sortBy).
                $pages = [];
                foreach (collect($c['pages'])->sortBy('position') as $page) {
                    $pages[] = $this->designer($page);
                }
                $collection->ranger(fn (): array => $pages);
                $importes['collections']++;
                $aConvertir += count(array_filter($pages, fn (array $page) => $page['a_convertir']));
            }

            // 3. Les annotations, toujours créées privées.
            foreach ($annotations as $a) {
                $designee = $this->designer($a);
                $membre->annotations()->create([...$designee, 'contenu' => $a['contenu'], 'est_publique' => false]);
                $importes['annotations']++;
                $aConvertir += (int) $designee['a_convertir'];
            }

            // Ce tableau devient la réponse 202 de la route d'import.
            return ['importes' => $importes, 'fusionnes' => $fusionnes, 'a_convertir' => $aConvertir];
        });
    }

    /**
     * L'adresse enregistrée chez nous, et s'il faudra la convertir (elle désigne une autre bibliothèque).
     *
     * @param  array{bibliotheque: string, adresse: string}  $ligne
     * @return array{adresse_id: int, a_convertir: bool}
     */
    private function designer(array $ligne): array
    {
        $bibliotheque = $this->bibliotheque($ligne['bibliotheque']);

        return [
            'adresse_id' => Adresse::enregistrer($bibliotheque, $ligne['adresse'])->id,
            'a_convertir' => ! $bibliotheque->est_locale, // vrai si l'adresse vient d'une autre bibliothèque
        ];
    }

    /** Le format d'export ne limite pas ces textes, mais notre réponse doit respecter les limites du contrat. */
    private function couper(string $texte, int $longueur): string
    {
        // mb_substr coupe en caractères (et pas en octets), pour ne jamais couper un « é » en deux.
        return mb_substr($texte, 0, $longueur);
    }

    /**
     * Petit cache, le temps d'un import : [clé => bibliothèque déjà cherchée], pour ne pas refaire la requête.
     *
     * @var array<string, Bibliotheque>
     */
    private array $connues = [];

    /**
     * Une bibliothèque que nous ne connaissons pas est gardée par son identifiant, sans URL ni date dans
     * l'annuaire : Bibliotheque::connues() l'ignore donc (ni proposée, ni interrogée) jusqu'à ce que
     * l'annuaire la donne. L'identifiant étant stable (règle 6), ce sera la même ligne.
     */
    private function bibliotheque(string $identifiant): Bibliotheque
    {
        $locale = $this->connues['locale'] ??= Bibliotheque::locale(); // la crée au besoin
        if ($identifiant === $locale->identifiant) {
            return $locale;
        }

        // Déjà dans le cache ? Sinon on la cherche en base ; toujours rien ? On la crée, état « inconnu ».
        return $this->connues['id:'.$identifiant] ??= Bibliotheque::query()->where('identifiant', $identifiant)->first()
            ?? Bibliotheque::query()->create([
                'identifiant' => $identifiant,
                'nom' => $identifiant,
                'url_actuelle' => '',
                'etat' => EtatBibliotheque::Inconnu,
                'echecs_consecutifs' => 0,
            ]);
    }
}
