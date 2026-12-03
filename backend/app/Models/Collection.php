<?php

namespace App\Models;

use App\Models\Concerns\Signalable;
use Closure;
use Database\Factories\CollectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * COLLECTION (M4, M5) : des pages rangées dans l'ordre (règle 8), privée par défaut.
 * Attention au nom : Illuminate\Support\Collection existe aussi ; importer App\Models\Collection.
 */
#[Fillable(['nom', 'description', 'est_publique'])]
class Collection extends Model
{
    /** @use HasFactory<CollectionFactory> */
    use HasFactory, Signalable; // signalements(), signalementDe() : V17, V18

    /**
     * Valeur par défaut côté modèle aussi : sans elle, une collection tout juste créée renverrait
     * est_publique = null (la base pose false, mais Eloquent ne relit pas la ligne après l'insertion).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['est_publique' => false];

    /** masque_le hors de #[Fillable] : seul un administrateur le pose (règle 14). */
    protected function casts(): array
    {
        return [
            'est_publique' => 'boolean',
            'masque_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Les pages dans l'ordre de lecture. Relation « plusieurs à plusieurs » par la table pivot
     * collection_pages ; la position est lue sur $adresse->rangement->position.
     * Ajouter : $collection->pages()->attach($adresse->id, ['position' => 3]).
     *
     * @return BelongsToMany<Adresse, $this, CollectionPage, 'rangement'>
     */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Adresse::class, 'collection_pages')
            ->using(CollectionPage::class)
            ->as('rangement')
            ->withPivot('position', 'a_convertir')
            ->orderByPivot('position'); // toujours dans l'ordre des positions, sans avoir à le redemander
    }

    /**
     * Les pages montrées au public : toutes, sauf celles qui contiennent un texte banni appliqué (règle 18).
     * Les autres gardent leur position. Une relation à part : elle se charge et se compte (withCount) comme pages().
     *
     * @return BelongsToMany<Adresse, $this, CollectionPage, 'rangement'>
     */
    public function pagesMontrees(): BelongsToMany
    {
        // « adresses. » devant la colonne : la requête joint deux tables, on précise laquelle.
        return $this->pages()->whereNull('adresses.texte_banni_id');
    }

    /**
     * Ce que tout le monde peut voir : une collection publique qu'un administrateur n'a pas masquée (règle 14).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibles(Builder $query): void
    {
        $query->where('est_publique', true)->whereNull('masque_le');
    }

    /**
     * Changer le rangement des pages (M4) : insérer, retirer, réordonner. $changer reçoit les pages dans
     * l'ordre et renvoie la nouvelle liste ; les positions sont ensuite renumérotées 1, 2, 3… sans trou.
     *
     * Tout est réécrit au lieu de décaler des positions une par une : la clé (collection_id, position)
     * refuserait deux lignes à la même position pendant le décalage. La transaction rend le changement
     * entier ou nul.
     *
     * @param  Closure(list<array{adresse_id: int, a_convertir: bool}>): list<array{adresse_id: int, a_convertir: bool}>  $changer
     */
    public function ranger(Closure $changer): void
    {
        // DB::transaction : tout ce qui est dans la fonction réussit ensemble, ou rien n'est gardé (en cas
        // d'exception, la base revient à l'état d'avant).
        DB::transaction(function () use ($changer): void {
            $table = DB::table('collection_pages')->where('collection_id', $this->id);

            $actuelles = [];
            // clone : une copie de la requête, pour garder $table intacte (elle sert plus bas au delete).
            foreach ($table->clone()->orderBy('position')->get(['adresse_id', 'a_convertir']) as $ligne) {
                $actuelles[] = ['adresse_id' => (int) $ligne->adresse_id, 'a_convertir' => (bool) $ligne->a_convertir];
            }

            $nouvelles = [];
            // $i : l'indice dans la liste (0, 1, 2…) ; la position commence à 1.
            foreach ($changer($actuelles) as $i => $ligne) {
                $nouvelles[] = ['collection_id' => $this->id, 'position' => $i + 1, ...$ligne];
            }

            $table->delete();
            foreach (array_chunk($nouvelles, 500) as $paquet) { // une base limite le nombre de valeurs par requête
                DB::table('collection_pages')->insert($paquet);
            }

            $this->touch(); // la collection est modifiée : updated_at avance
        });
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class);
    }
}
