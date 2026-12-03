<?php

namespace App\Models;

use Database\Factories\MarquePageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MARQUE_PAGE (règle 7) : privé, unique par (membre, page).
 *
 * @property bool $a_convertir Adresse importée qui désigne encore l'ancienne bibliothèque (M12).
 */
#[Fillable(['adresse_id', 'titre', 'a_convertir'])]
class MarquePage extends Model
{
    /** @use HasFactory<MarquePageFactory> */
    use HasFactory;

    const UPDATED_AT = null; // seulement created_at : un marque-page se garde ou se supprime

    /**
     * Valeur par défaut côté modèle aussi : Eloquent ne relit pas la ligne après l'insertion.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        return [
            'a_convertir' => 'boolean',
        ];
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
