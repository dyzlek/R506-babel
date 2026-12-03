<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\ListRecords;

// La page « liste » de UserResource (tout est hérité de ListRecords).
class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;
}
