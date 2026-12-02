<?php

namespace App\Babel;

use App\Enums\StatutTexteBanni;
use App\Exceptions\ErreurApi;
use App\Jobs\ReverifierPublications;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Reseau\LecteurPages;
use Babel\Moteur\Moteur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les textes bannis (A5, A7, règles 16 à 18, « Comment un texte banni masque ce qui est publié » du CDC).
 *
 * Idée : un même texte figure dans un nombre astronomique de pages, on ne peut pas toutes les trouver.
 * On vérifie donc les pages que quelqu'un a DÉSIGNÉES (enregistrées dans ADRESSE et visées par un contenu
 * publié). Une page n'est jamais masquée ni supprimée : on marque l'adresse (texte_banni_id), et ce qui est
 * publié vers elle n'est plus montré au public (règle 18).
 *
 * Une page d'une AUTRE bibliothèque ne se lit que chez elle (POST /lectures, App\Reseau\LecteurPages). Si elle
 * ne répond pas, on ne peut rien conclure : la marque de l'adresse reste telle qu'elle était.
 *
 * Le fichier a deux parties : les décisions de l'administrateur, puis la vérification des pages.
 */
final class Moderation
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Normaliseur $normaliseur,
        private readonly LecteurPages $lecteur,
    ) {}

    /* ---------- Les décisions de l'administrateur (back-office) ---------- */

    /**
     * A5 : déclarer un texte banni ici. Normalisé (règle 16 : stocké en clair, normalisé), appliqué tout
     * de suite (règle 17), avec notre bibliothèque pour origine. S'il existe déjà (même empreinte), on
     * l'applique au lieu d'en créer un second.
     */
    public function declarer(string $texte, ?string $motif = null): TexteBanni
    {
        $normalise = $this->normaliseur->normaliser($texte);
        if ($normalise === '' || mb_strlen($normalise) > Moteur::LONGUEUR_PAGE) {
            throw ErreurApi::une(
                $normalise === '' ? 'ERR_EMPTY_QUERY' : 'ERR_TEXT_TOO_LONG',
                'texte',
                'Un texte banni fait de 1 à 3 200 caractères une fois normalisé.',
            );
        }

        $banni = TexteBanni::query()->firstOrNew(['empreinte' => TexteBanni::empreinteDe($normalise)]);
        if (! $banni->exists) {
            $banni->fill(['texte' => $normalise, 'motif' => $motif, 'origine_id' => Bibliotheque::locale()->id]);
        }

        $this->appliquer($banni);

        return $banni;
    }

    /**
     * A5 (déclaré ici) ou A7 (proposé par un pair) : appliquer.
     *  1. le chercher avec le moteur, modes exact et bruit, et marquer les adresses obtenues si elles sont
     *     enregistrées (étape 1 du CDC) ;
     *  2. une tâche de fond relit les pages déjà désignées par du contenu publié (étape 2).
     */
    public function appliquer(TexteBanni $banni): void
    {
        $banni->forceFill(['statut' => StatutTexteBanni::Applique, 'decide_le' => now()])->save();

        $empreintes = array_map(
            fn (string $mode) => Adresse::empreinteDe($this->moteur->chercher($banni->texte, $mode)),
            ['exact', 'bruit'],
        );
        Adresse::query()
            ->where('bibliotheque_id', Bibliotheque::locale()->id)
            ->whereIn('empreinte', $empreintes)
            ->whereNull('texte_banni_id') // règle 18 : le premier texte trouvé suffit
            ->update(['texte_banni_id' => $banni->id]);

        ReverifierPublications::dispatch();
    }

    /**
     * A5 lever un bannissement déclaré ici, ou A7 rejeter un texte proposé. Statut « rejete » : il n'est
     * plus publié (règle 17). Ses marques sont retirées, puis les pages concernées sont revérifiées contre
     * les autres textes appliqués (étape 5 du CDC). Rien n'est supprimé : on garde la trace de la décision.
     */
    public function rejeter(TexteBanni $banni): void
    {
        DB::transaction(function () use ($banni): void {
            $banni->forceFill(['statut' => StatutTexteBanni::Rejete, 'decide_le' => now()])->save();

            $marquees = Adresse::query()->where('texte_banni_id', $banni->id)->with('bibliotheque')->get();
            Adresse::query()->where('texte_banni_id', $banni->id)->update(['texte_banni_id' => null]);

            foreach ($marquees as $adresse) {
                $adresse->texte_banni_id = null;
                $this->verifier($adresse);
            }
        });
    }

    /**
     * A7 : avant d'appliquer un texte proposé, montrer ce qui serait masqué (étape 4 de la modération en
     * réseau) : le nombre de nos pages désignées par un contenu publié qui le contiennent. Rien n'est écrit.
     */
    public function apercu(TexteBanni $banni): int
    {
        return $this->adressesPubliees()
            ->filter(fn (Adresse $adresse) => collect($this->lecteur->lire($this->pagesDe($adresse)))
                ->contains(fn (?string $texte) => $this->contient($texte, $banni)))
            ->count();
    }

    /* ---------- La vérification des pages ---------- */

    /**
     * Revérifie une adresse : la marque du premier texte appliqué trouvé dans sa page, ou retire la marque.
     * Sert à la publication (annotation, collection, lien court), au rejet d'un texte et à la tâche de nuit.
     */
    public function verifier(Adresse $adresse): void
    {
        $appliques = $this->appliques();
        $textes = $this->textesDe($adresse, $appliques);

        $illisible = in_array(null, $textes, true); // un pair n'a pas répondu : on ne peut rien conclure
        if ($illisible) {
            return;
        }

        $trouve = $this->premierDans($textes, $appliques);
        if ($trouve?->id !== $adresse->texte_banni_id) {
            $adresse->forceFill(['texte_banni_id' => $trouve?->id])->save();
        }
    }

    /**
     * Étape 3 du CDC : au moment de publier, lire la page visée (les 410 pages pour un livre, étape 4) et
     * y chercher les textes bannis appliqués. Renvoie le premier trouvé, ou null.
     */
    public function texteBanniDans(Adresse $adresse): ?TexteBanni
    {
        $appliques = $this->appliques();

        return $this->premierDans($this->textesDe($adresse, $appliques), $appliques);
    }

    /**
     * V21 : parmi des pages d'un pair (sa collection, ses pages populaires), celles qu'on peut montrer : lues, et
     * sans aucun de NOS textes bannis appliqués (chaque bibliothèque décide pour elle). Une page qu'on n'a pas pu
     * lire n'est pas montrée : on ne montre que ce qu'on a vérifié.
     *
     * @param  array<int|string, PageDesignee>  $pages
     * @return array<int|string, bool> avec les mêmes clés
     */
    public function montrables(array $pages): array
    {
        $appliques = $this->appliques();
        if ($appliques->isEmpty()) {
            return array_fill_keys(array_keys($pages), true); // le cas le plus fréquent : rien à lire
        }

        return array_map(
            fn (?string $texte): bool => $texte !== null
                && $appliques->doesntContain(fn (TexteBanni $banni) => $this->contient($texte, $banni)),
            $this->lecteur->lire($pages),
        );
    }

    /** La tâche de nuit (ReverifierPublications) : revérifie tout ce qui est publié. Renvoie le nombre d'adresses. */
    public function toutReverifier(): int
    {
        return $this->adressesPubliees()->each(fn (Adresse $adresse) => $this->verifier($adresse))->count();
    }

    /**
     * Étape 2 du CDC : les adresses de chez nous désignées par ce qui est publié (annotation publique,
     * page d'une collection publique, lien court vers une page ou un livre). Lues une fois chacune.
     *
     * @return Collection<int, Adresse>
     */
    public function adressesPubliees(): Collection
    {
        return Adresse::query()
            ->where('bibliotheque_id', Bibliotheque::locale()->id)
            ->where(fn (Builder $q) => $q
                ->whereHas('annotations', fn (Builder $a) => $a->where('est_publique', true))
                ->orWhereHas('collections', fn (Builder $c) => $c->where('est_publique', true))
                ->orWhereHas('liensCourts'))
            ->with('bibliotheque')
            ->get();
    }

    /* ---------- Les outils internes ---------- */

    /**
     * Les textes bannis appliqués chez nous, lus une seule fois par vérification.
     *
     * @return Collection<int, TexteBanni>
     */
    private function appliques(): Collection
    {
        return TexteBanni::query()->where('statut', StatutTexteBanni::Applique)->orderBy('id')->get();
    }

    /**
     * Les pages d'une adresse : la page elle-même, ou les 410 d'un livre. Le seul endroit qui le calcule.
     *
     * @return list<PageDesignee>
     */
    private function pagesDe(Adresse $adresse): array
    {
        $adresse->loadMissing('bibliotheque');
        $livre = Adresse::livreDe($adresse->ecriture());
        $numeros = $adresse->estUnLivre() ? range(1, Moteur::PAGES) : [(int) $adresse->page];

        return array_map(
            fn (int $numero) => new PageDesignee($adresse->bibliotheque->identifiant, $livre.':'.$numero),
            $numeros,
        );
    }

    /**
     * Le texte des pages d'une adresse, d'ici ou d'ailleurs (null pour une page illisible : pair injoignable).
     * Sans texte banni appliqué, rien à chercher : on ne lit rien.
     *
     * @param  Collection<int, TexteBanni>  $appliques
     * @return list<string|null>
     */
    private function textesDe(Adresse $adresse, Collection $appliques): array
    {
        return $appliques->isEmpty() ? [] : array_values($this->lecteur->lire($this->pagesDe($adresse)));
    }

    /**
     * Le premier texte appliqué présent dans l'une de ces pages, ou null.
     *
     * @param  list<string|null>  $textes
     * @param  Collection<int, TexteBanni>  $appliques
     */
    private function premierDans(array $textes, Collection $appliques): ?TexteBanni
    {
        return $appliques->first(fn (TexteBanni $banni) => collect($textes)
            ->contains(fn (?string $texte) => $this->contient($texte, $banni)));
    }

    /** Une page contient-elle ce texte banni ? Une page illisible (null) ne contient rien. */
    private function contient(?string $texte, TexteBanni $banni): bool
    {
        return $texte !== null && str_contains($texte, $banni->texte);
    }
}
