<?php

namespace App\Jobs;

use App\Babel\PageDesignee;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Reseau\LecteurPages;
use Babel\Moteur\Moteur;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * M12 : convertir les adresses importées qui désignent encore une autre bibliothèque.
 *
 * Une adresse ne veut rien dire sans sa clé : la page « 0-w1-s1-v1:1 » d'un pair n'a pas le même texte chez nous.
 * On lit donc la page chez son origine (POST /lectures, 50 par appel), puis on retrouve ce même texte ICI avec
 * chercher(texte, 'page') : c'est la propriété du moteur, chercher(lire($a), 'page') donne l'adresse qui porte
 * exactement ce texte. Le marque-page, la page de collection ou l'annotation passe alors sur notre adresse.
 *
 * Lancée après chaque import, puis toutes les 10 minutes (routes/console.php) : une page dont l'origine ne répond
 * pas reste à convertir et sera réessayée. ShouldBeUnique : jamais deux conversions en même temps.
 */
// Une tâche (« job ») : ConvertirAdressesImportees::dispatch() la range dans la file (table jobs), et
// « php artisan queue:work » l'exécute plus tard, hors de la requête HTTP. ShouldQueue : passer par la file.
class ConvertirAdressesImportees implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** La date de la dernière tentative pour ce membre (GET /app/moi/import), gardée dans le cache. */
    public static function cleTentative(int $membre): string
    {
        return 'import:derniere-tentative:'.$membre;
    }

    /** Le moteur est injecté ici, jamais dans le constructeur : une tâche en file est sérialisée, et lui refuse de l'être. */
    public function handle(LecteurPages $lecteur, Moteur $moteur): void
    {
        // pluck : une seule colonne, en liste ; merge : met les listes bout à bout ; unique : retire les doublons.
        $adresseIds = MarquePage::query()->where('a_convertir', true)->pluck('adresse_id')
            ->merge(CollectionPage::query()->where('a_convertir', true)->pluck('adresse_id'))
            ->merge(Annotation::query()->where('a_convertir', true)->pluck('adresse_id'))
            ->unique();
        if ($adresseIds->isEmpty()) {
            return;
        }

        $membres = MarquePage::query()->where('a_convertir', true)->pluck('user_id')
            ->merge(Annotation::query()->where('a_convertir', true)->pluck('user_id'))
            ->merge(Collection::query()->whereHas('pages', fn ($q) => $q->where('collection_pages.a_convertir', true))->pluck('user_id'))
            ->unique();

        // keyBy('id') : la liste devient un tableau indexé par id ($anciennes[12]). Les textes reviennent
        // avec ces mêmes clés, d'où $ancienneId dans la boucle.
        $anciennes = Adresse::query()->with('bibliotheque')->whereIn('id', $adresseIds)->get()->keyBy('id');
        $textes = $lecteur->lire($anciennes->map(fn (Adresse $a) => new PageDesignee($a->bibliotheque->identifiant, $a->ecriture()))->all());

        $ici = Bibliotheque::locale();
        foreach ($textes as $ancienneId => $texte) {
            if ($texte === null) {
                continue; // origine injoignable : réessayée au prochain passage
            }

            $nouvelle = Adresse::enregistrer($ici, $moteur->chercher($texte, 'page'));
            DB::transaction(fn () => $this->deplacer((int) $ancienneId, $nouvelle->id));
        }

        foreach ($membres as $membre) {
            // Cache::put(clé, valeur, jusqu'à quand) : gardée 30 jours.
            Cache::put(self::cleTentative((int) $membre), now()->toIso8601String(), now()->addDays(30));
        }
    }

    /** Fait passer sur la nouvelle adresse tout ce qui attendait d'être converti sur l'ancienne. */
    private function deplacer(int $ancienne, int $nouvelle): void
    {
        foreach (MarquePage::query()->where('adresse_id', $ancienne)->where('a_convertir', true)->get() as $marquePage) {
            // Règles 7 et 20 : ce membre a déjà cette page en marque-page chez nous, on fusionne.
            $doublon = MarquePage::query()->where('user_id', $marquePage->user_id)->where('adresse_id', $nouvelle)->exists();
            $doublon ? $marquePage->delete() : $marquePage->forceFill(['adresse_id' => $nouvelle, 'a_convertir' => false])->save();
        }

        // Une page peut revenir deux fois dans une collection (la clé est la position) : pas de doublon possible.
        CollectionPage::query()->where('adresse_id', $ancienne)->where('a_convertir', true)
            ->update(['adresse_id' => $nouvelle, 'a_convertir' => false]);
        Annotation::query()->where('adresse_id', $ancienne)->where('a_convertir', true)
            ->update(['adresse_id' => $nouvelle, 'a_convertir' => false]);
    }
}
