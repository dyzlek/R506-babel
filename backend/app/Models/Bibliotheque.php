<?php

namespace App\Models;

use App\Babel\Contrat;
use App\Enums\EtatBibliotheque;
use App\Exceptions\RegleNonRespectee;
use Carbon\CarbonImmutable;
use Database\Factories\BibliothequeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BIBLIOTHEQUE (règles 5 et 6). Notre bibliothèque est la ligne est_locale : une page d'ici et une page
 * d'ailleurs se manipulent de la même façon (M13).
 *
 * Les types après casts(), pour PHPStan (il ne lit que le type des colonnes dans les migrations) :
 *
 * @property EtatBibliotheque $etat
 * @property int $echecs_consecutifs
 * @property CarbonImmutable|null $dernier_contact_le
 * @property CarbonImmutable|null $vue_annuaire_le Date de la dernière annonce du pair vue dans l'annuaire.
 * @property CarbonImmutable|null $cle_changee_le
 */
#[Table(timestamps: false)]
#[Fillable(['identifiant', 'nom', 'description', 'url_actuelle', 'etat', 'echecs_consecutifs', 'dernier_contact_le', 'vue_annuaire_le', 'empreinte_cle', 'cle_changee_le', 'application_web'])]
class Bibliotheque extends Model
{
    /** @use HasFactory<BibliothequeFactory> */
    use HasFactory;

    /**
     * est_locale n'est pas dans #[Fillable] : on ne devient pas « la bibliothèque locale » par un
     * formulaire. Elle s'affecte à la main (seeder, back-office A8).
     */
    protected function casts(): array
    {
        return [
            'est_locale' => 'boolean',
            'etat' => EtatBibliotheque::class,
            'echecs_consecutifs' => 'integer',
            'dernier_contact_le' => 'datetime',
            'vue_annuaire_le' => 'datetime',
            'cle_changee_le' => 'datetime',
        ];
    }

    /**
     * booted() : appelée une fois par Laravel au chargement du modèle. On y branche des « événements » :
     * static::saving(fn) lance fn juste avant chaque enregistrement (création ou modification).
     */
    protected static function booted(): void
    {
        // Règle 5 : une seule ligne est_locale. La base le garantit (index unique partiel) ; ici, on
        // le dit en clair avant d'écrire.
        static::saving(function (Bibliotheque $bibliotheque): void {
            if ($bibliotheque->est_locale && static::query()
                ->where('est_locale', true)
                ->whereKeyNot($bibliotheque->getKey()) // sauf elle-même (cas d'une modification)
                ->exists()) {
                throw new RegleNonRespectee('Règle 5 : une seule bibliothèque peut être la bibliothèque locale.');
            }
        });
    }

    /**
     * La ligne de notre bibliothèque. Créée au premier besoin à partir de config/bibliotheque.php
     * (valeurs de départ : identifiant remis par la plateforme, nom, description) ; ensuite, c'est
     * l'administrateur qui change le nom et la description dans le back-office (A8), et la base fait foi.
     */
    public static function locale(): self
    {
        $locale = static::query()->where('est_locale', true)->first();
        if ($locale !== null) {
            return $locale;
        }

        // new self([...]) crée l'objet en mémoire avec ces colonnes ; rien n'est écrit avant save().
        $locale = new self([
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => config('bibliotheque.nom'),
            'description' => config('bibliotheque.description'),
            'url_actuelle' => config('app.url'),
            'etat' => EtatBibliotheque::EnLigne,
            'echecs_consecutifs' => 0,
        ]);
        $locale->est_locale = true; // hors #[Fillable], affecté à la main
        $locale->save();

        return $locale;
    }

    /**
     * Les bibliothèques du réseau : la nôtre, et celles vues dans l'annuaire. Un compte importé (M12) peut
     * citer une bibliothèque que l'annuaire ne connaît pas : on garde son identifiant pour l'adresse, mais on
     * ne la propose pas et on ne l'interroge jamais.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function connues(Builder $query): void
    {
        // where(fn …) met le « ou » entre parenthèses en SQL : (est_locale OU vue dans l'annuaire).
        $query->where(fn (Builder $q) => $q->where('est_locale', true)->orWhereNotNull('vue_annuaire_le'));
    }

    /**
     * Les autres bibliothèques connues (sans la nôtre), par ordre alphabétique.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pairs(Builder $query): void
    {
        // Un scope peut en appeler un autre : connues() ci-dessus.
        $query->connues()->where('est_locale', false)->orderBy('identifiant');
    }

    /**
     * En ligne pour l'annuaire (annoncée depuis moins de 15 minutes) ET pas hors ligne pour nous (moins de
     * 3 échecs de suite). Une bibliothèque jamais contrôlée (« inconnue ») est interrogeable : c'est le seul
     * moyen de savoir si elle répond. Sert à la recherche réseau et au relevé des textes bannis.
     */
    public function estInterrogeable(): bool
    {
        return ! $this->est_locale
            && $this->etat !== EtatBibliotheque::HorsLigne
            && $this->vue_annuaire_le !== null
            // now()->subMinutes(15) : la date d'il y a 15 minutes (Carbon, la bibliothèque de dates de Laravel).
            && $this->vue_annuaire_le->greaterThan(now()->subMinutes(Contrat::ANNONCE_VALABLE_MINUTES));
    }

    /** @return HasMany<Adresse, $this> */
    public function adresses(): HasMany
    {
        return $this->hasMany(Adresse::class);
    }

    /**
     * Textes que cette bibliothèque a bannis en premier (règle 16).
     *
     * @return HasMany<TexteBanni, $this>
     */
    public function textesBannis(): HasMany
    {
        return $this->hasMany(TexteBanni::class, 'origine_id');
    }
}
