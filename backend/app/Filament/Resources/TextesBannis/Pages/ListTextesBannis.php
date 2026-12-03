<?php

namespace App\Filament\Resources\TextesBannis\Pages;

use App\Filament\Resources\TextesBannis\TexteBanniResource;
use Filament\Resources\Pages\ListRecords;

// La page « liste » de TexteBanniResource (tout est hérité de ListRecords).
class ListTextesBannis extends ListRecords
{
    protected static string $resource = TexteBanniResource::class;
}
