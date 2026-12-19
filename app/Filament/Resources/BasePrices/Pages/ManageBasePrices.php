<?php

namespace App\Filament\Resources\BasePrices\Pages;

use App\Filament\Resources\BasePrices\BasePriceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBasePrices extends ManageRecords
{
    protected static string $resource = BasePriceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
