<?php

namespace App\Filament\Widgets\Reports;

use App\Services\ReportData;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

class TechniciansTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Technicians';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => ReportData::fromFilters($this->pageFilters)->technicians()->keyBy('key')->all())
            ->paginated(false)
            ->emptyStateHeading('No completed jobs in this period')
            ->columns([
                TextColumn::make('technician'),
                TextColumn::make('jobs')->label('Jobs')->alignEnd(),
                TextColumn::make('extras')->label('On-site extras')->money('PHP')->alignEnd(),
                TextColumn::make('revenue')->label('Job value')->money('PHP')->alignEnd(),
            ]);
    }
}
