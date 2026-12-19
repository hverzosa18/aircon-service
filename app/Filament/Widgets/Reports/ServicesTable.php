<?php

namespace App\Filament\Widgets\Reports;

use App\Services\ReportData;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

class ServicesTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Services on completed jobs';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => ReportData::fromFilters($this->pageFilters)->services()->keyBy('key')->all())
            ->paginated(false)
            ->emptyStateHeading('No completed jobs in this period')
            ->columns([
                TextColumn::make('service'),
                TextColumn::make('units')->alignEnd(),
                TextColumn::make('revenue')->label('Quoted revenue')->money('PHP')->alignEnd(),
            ]);
    }
}
