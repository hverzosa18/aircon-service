<?php

namespace App\Filament\Resources\TravelZones\Pages;

use App\Filament\Resources\TravelZones\TravelZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTravelZones extends ManageRecords
{
    protected static string $resource = TravelZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
