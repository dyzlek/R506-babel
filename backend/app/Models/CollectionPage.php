<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * COLLECTION_PAGE (règle 8) : une ligne de la table pivot entre collections et adresses.
 *
 * Clé primaire composée (collection_id, position), comme au MLD. Eloquent ne sait pas retrouver un
 * modèle par une clé composée (find(), update() d'un modèle seul) : on ne s'en sert donc pas comme
 * d'un modèle autonome, on passe par les relations Collection::pages() et Adresse::collections()
 * et Collection::ranger(), qui écrivent la table pivot par ses deux colonnes.
 *
 * @property int $position
 * @property bool $a_convertir Adresse importée qui désigne encore l'ancienne bibliothèque (M12).
 */
// Pivot : modèle d'une ligne de table de liaison. timestamps: false : pas de created_at/updated_at ici.
#[Table('collection_pages', timestamps: false)]
class CollectionPage extends Pivot
{
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'a_convertir' => 'boolean',
        ];
    }
}
