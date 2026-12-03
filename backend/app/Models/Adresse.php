<?php

namespace App\Models;

use App\Babel\Validateur;
use App\Exceptions\RegleNonRespectee;
use Database\Factories\AdresseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ADRESSE (règles 1 à 4) : une page (ou un livre, page nulle) désignée par quelqu'un, dans une bibliothèque.
 * Jamais le texte : le moteur le recalcule à partir de l'adresse (règle 1).
 *
 * Un modèle Eloquent (« extends Model ») = une table. Une instance = une ligne : $adresse->mur lit la colonne
 * mur. Laravel devine le nom de la table (adresses) à partir du nom de la classe.
 *
 * Les lignes « @property » ne créent rien : elles disent à l'éditeur et à PHPStan quelles colonnes existent,
 * avec leur type. « -read » : calculée par une requête, pas une vraie colonne.
 *
 * @property int $id
 * @property int $bibliotheque_id
 * @property string $hexagone
 * @property int $mur
 * @property int $etagere
 * @property int $volume
 * @property int|null $page
 * @property string $empreinte
 * @property string $empreinte_livre
 * @property int|null $texte_banni_id
 * @property-read int|string|null $votes_sum_valeur Présent seulement avec avecScore().
 * @property-read int|null $marque_pages_count Présent seulement avec avecScore().
 * @property-read Vote $vote La ligne de votes, présente seulement quand l'adresse est chargée par User::pagesVotees().
 * @property-read CollectionPage $rangement La ligne de collection_pages, présente seulement quand l'adresse est chargée par Collection::pages().
 */
// #[Fillable] : les seules colonnes qu'on peut remplir d'un coup (create, fill). Les autres sont protégées :
// un champ en trop dans une requête ne peut pas les modifier (« mass assignment »).
#[Fillable(['bibliotheque_id', 'hexagone', 'mur', 'etagere', 'volume', 'page', 'empreinte', 'empreinte_livre'])]
class Adresse extends Model
{
    /** @use HasFactory<AdresseFactory> */
    use HasFactory; // Adresse::factory() : fabrique de fausses adresses pour les tests et le seeder

    /** Le MLD a cree_le mais pas de date de mise à jour : une adresse ne change pas. */
    const UPDATED_AT = null;

    /** casts : convertit la valeur lue en base vers le bon type PHP (SQLite rend parfois des textes). */
    protected function casts(): array
    {
        return [
            'mur' => 'integer',
            'etagere' => 'integer',
            'volume' => 'integer',
            'page' => 'integer',
        ];
    }

    /* ========== Enregistrer et écrire une adresse ========== */

    /**
     * Retrouve ou enregistre une adresse (règle 2 : une seule ligne par bibliothèque et par adresse).
     *
     * L'adresse doit être écrite sous sa seule forme valide : sinon la même page aurait deux empreintes.
     * On la passe donc par F5 (Validateur) avant de la découper.
     */
    // static : la méthode s'appelle sur la classe (Adresse::enregistrer(...)), sans objet ; « self » : renvoie une Adresse.
    public static function enregistrer(Bibliotheque $bibliotheque, string $adresse): self
    {
        // F5 d'abord ; une fois l'adresse valide, le motif ne sert plus qu'à la découper
        // (le 5e groupe, :page, est absent pour un livre).
        // preg_match range dans $m ce que capture chaque groupe entre parenthèses : $m[1] l'hexagone, $m[2] le mur…
        if (! app(Validateur::class)->valider($adresse)->valide
            || preg_match('/\A([0-9a-z]+)-w(\d)-s(\d)-v(\d+)(?::(\d+))?\z/', $adresse, $m) !== 1) {
            throw new RegleNonRespectee('Règle 2 : seule une adresse valide (F5) peut être enregistrée.');
        }

        // firstOrCreate(recherche, valeurs) : renvoie la ligne qui correspond à « recherche » si elle existe,
        // sinon la crée avec recherche + valeurs. D'où une seule ligne par page et par bibliothèque.
        return static::query()->firstOrCreate(
            ['bibliotheque_id' => $bibliotheque->id, 'empreinte' => self::empreinteDe($adresse)],
            [
                'hexagone' => $m[1],
                'mur' => (int) $m[2],
                'etagere' => (int) $m[3],
                'volume' => (int) $m[4],
                'page' => isset($m[5]) ? (int) $m[5] : null,
                'empreinte_livre' => self::empreinteDe(self::livreDe($adresse)),
            ],
        );
    }

    /** SHA-256 de l'adresse écrite (règles 2 et 3) : 64 caractères hexadécimaux. */
    public static function empreinteDe(string $adresse): string
    {
        return hash('sha256', $adresse);
    }

    /** L'adresse du livre qui contient cette page : la même, sans « :page ». */
    public static function livreDe(string $adresse): string
    {
        // explode coupe le texte au « : » ; [0] garde la partie avant (tout le texte s'il n'y a pas de « : »).
        return explode(':', $adresse, 2)[0];
    }

    /** L'adresse écrite, telle que le moteur la lit : hexagone-wM-sE-vV[:page]. */
    public function ecriture(): string
    {
        // sprintf remplit le modèle : chaque %s (texte) ou %d (nombre) prend la valeur suivante, dans l'ordre.
        $livre = sprintf('%s-w%d-s%d-v%d', $this->hexagone, $this->mur, $this->etagere, $this->volume);

        return $this->page === null ? $livre : $livre.':'.$this->page;
    }

    /**
     * L'adresse telle que le contrat la montre partout : toujours avec sa bibliothèque, pour savoir où lire
     * la page (M13). La relation « bibliotheque » doit être chargée (with) : pas de requête cachée.
     *
     * @return array{bibliotheque: string, adresse: string}
     */
    public function designation(): array
    {
        return ['bibliotheque' => $this->bibliotheque->identifiant, 'adresse' => $this->ecriture()];
    }

    /* ========== Chercher et compter ==========
     * #[Scope] : un morceau de requête réutilisable. Déclaré ici « designant(...) », il s'appelle ailleurs
     * Adresse::query()->designant($bibliotheque, $adresse)->first(). Laravel passe lui-même $query.
     */

    /**
     * Retrouver une adresse sans l'enregistrer, par son index unique (règle 2) : pour lire.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function designant(Builder $query, Bibliotheque $bibliotheque, string $adresse): void
    {
        $query->where('bibliotheque_id', $bibliotheque->id)->where('empreinte', self::empreinteDe($adresse));
    }

    /**
     * Charge ce qu'il faut pour score() : deux sous-requêtes dans LA requête, quel que soit le nombre de pages.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function avecScore(Builder $query): void
    {
        // withSum ajoute la colonne votes_sum_valeur (somme des votes), withCount marque_pages_count.
        $query->withSum('votes', 'valeur')->withCount('marquePages');
    }

    /**
     * Le score d'une page (règle 10), calculé, jamais stocké : somme des votes (+1 ou −1) et nombre de
     * marque-pages. Un total anonyme. La même formule pour les pages populaires, la page lue et le vote.
     */
    public function score(): int
    {
        return (int) $this->votes_sum_valeur + (int) $this->marque_pages_count;
    }

    /** Règle 4 : un livre entier est une adresse sans page. */
    public function estUnLivre(): bool
    {
        return $this->page === null;
    }

    /* ========== Relations ==========
     * Une relation décrit un lien entre tables. belongsTo : cette ligne porte la clé étrangère
     * (bibliotheque_id → la bibliothèque) ; hasMany : d'autres lignes pointent vers celle-ci (les votes de la
     * page). $adresse->votes lit la relation ; with('votes') la charge à l'avance pour toute une liste.
     */

    /** @return BelongsTo<Bibliotheque, $this> */
    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class);
    }

    /**
     * Règle 18 : le texte banni appliqué trouvé dans la page, s'il y en a un.
     *
     * @return BelongsTo<TexteBanni, $this>
     */
    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class);
    }

    /** @return HasMany<MarquePage, $this> */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class);
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    /**
     * Pour compter les votes (pages populaires, règle 10).
     *
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class);
    }

    /** @return BelongsToMany<Collection, $this, CollectionPage, 'rangement'> */
    public function collections(): BelongsToMany
    {
        // belongsToMany : plusieurs à plusieurs, par la table pivot collection_pages. using : la classe de la
        // ligne pivot ; as : son nom ($page->rangement) ; withPivot : la colonne en plus à lire (position).
        return $this->belongsToMany(Collection::class, 'collection_pages')
            ->using(CollectionPage::class)
            ->as('rangement')
            ->withPivot('position');
    }
}
