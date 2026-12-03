<?php

namespace App\Filament\Resources\Bibliotheques\Pages;

use App\Filament\Resources\Bibliotheques\BibliothequeResource;
use Filament\Resources\Pages\ListRecords;

// La page « liste » de BibliothequeResource. Tout est hérité de ListRecords : il suffit de dire quelle Resource.
class ListBibliotheques extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;
}
