<?php

namespace App\Models\Concerns;

use App\Models\Signalement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un contenu publié qu'on peut signaler (V17) : annotation, collection, lien court. Jamais une page.
 *
 * V18 et règle 15 : chacun ne voit plus ce qu'il a signalé. C'est l'application web qui le retire, avec
 * GET /app/moi/signalements pour un membre, ou la liste gardée par le navigateur pour un visiteur (contrat).
 * Le serveur ne filtre donc pas : il répond la même chose à tout le monde.
 *
 * @phpstan-require-extends Model
 */
// trait : un paquet de méthodes qu'on « colle » dans plusieurs classes avec « use Signalable; ».
trait Signalable
{
    /** @return HasMany<Signalement, $this> */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class);
    }

    /** Le signalement que ce membre a déjà fait de ce contenu. Un visiteur (null) n'est pas reconnu. */
    public function signalementDe(?User $membre): ?Signalement
    {
        return $membre === null ? null : $this->signalements()->where('auteur_id', $membre->id)->first();
    }
}
