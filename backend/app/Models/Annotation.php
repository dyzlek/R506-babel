<?php

namespace App\Models;

use App\Models\Concerns\Signalable;
use Database\Factories\AnnotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ANNOTATION (règle 9) : au plus 2 000 caractères, publique ou privée au choix de son auteur.
 *
 * @property bool $a_convertir Adresse importée qui désigne encore l'ancienne bibliothèque (M12).
 */
#[Fillable(['adresse_id', 'contenu', 'est_publique', 'a_convertir'])]
class Annotation extends Model
{
    /** @use HasFactory<AnnotationFactory> */
    use HasFactory, Signalable; // signalements(), signalementDe() : V17, V18

    /**
     * Valeur par défaut côté modèle aussi : Eloquent ne relit pas la ligne après l'insertion.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        return [
            'est_publique' => 'boolean',
            'a_convertir' => 'boolean',
            'masque_le' => 'datetime',
        ];
    }

    /**
     * Ce qu'un lecteur peut voir (V14) : les annotations publiques, ni masquées par un administrateur
     * (règle 14) ni posées sur une page qui contient un texte banni appliqué (règle 18) ; et toutes les
     * siennes, privées et masquées comprises. Sans lecteur (visiteur) : seulement les publiques.
     *
     * Les deux conditions sont entre parenthèses (where avec une fonction) : sans elles, le « ou » annulerait
     * les autres filtres de la requête.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    // ?User : un User ou null. Appel : Annotation::query()->visiblesPour($membre)->get().
    protected function visiblesPour(Builder $query, ?User $lecteur): void
    {
        // « use ($lecteur) » : rend la variable visible dans la fonction anonyme (function () {…}).
        // whereHas('adresse', …) : garde les annotations dont l'adresse respecte la condition (sous-requête SQL).
        $query->where(function (Builder $q) use ($lecteur): void {
            $q->where(fn (Builder $publiques) => $publiques
                ->where('est_publique', true)
                ->whereNull('masque_le')
                ->whereHas('adresse', fn (Builder $adresse) => $adresse->whereNull('texte_banni_id')));

            if ($lecteur !== null) {
                $q->orWhere('user_id', $lecteur->id);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
