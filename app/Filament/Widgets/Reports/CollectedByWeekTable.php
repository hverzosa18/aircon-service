<?php

namespace App\Filament\Widgets\Reports;

use App\Services\ReportData;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;

class CollectedByWeekTable extends TableWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Collected per week (table)';

    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => ReportData::fromFilters($this->pageFilters)->weekly()
                ->map(fn ($w) => $w + ['key' => $w['week']])->keyBy('key')->all())
            ->paginated(false)
            ->columns([
                TextColumn::make('label')->label('Week of'),
                TextColumn::make('amount')->label('Collected')->money('PHP')->alignEnd(),
            ]);
    }
}
