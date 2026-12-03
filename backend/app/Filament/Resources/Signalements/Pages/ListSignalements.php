<?php

namespace App\Filament\Resources\Signalements\Pages;

use App\Filament\Resources\Signalements\SignalementResource;
use Filament\Resources\Pages\ListRecords;

// La page « liste » de SignalementResource (tout est hérité de ListRecords).
class ListSignalements extends ListRecords
{
    protected static string $resource = SignalementResource::class;
}
