<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Reports\CollectedByWeekChart;
use App\Filament\Widgets\Reports\CollectedByWeekTable;
use App\Filament\Widgets\Reports\ReportStats;
use App\Filament\Widgets\Reports\ServicesTable;
use App\Filament\Widgets\Reports\TechniciansTable;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Reports extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'reports';

    protected static ?string $title = 'Reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 8;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('range')->label('Period')
                ->options([
                    'this_month' => 'This month',
                    'last_month' => 'Last month',
                    'last_90' => 'Last 90 days',
                    'this_year' => 'This year',
                    'custom' => 'Custom',
                ])
                ->default('this_month')
                ->selectablePlaceholder(false)
                ->afterStateUpdated(function (?string $state, Set $set) {
                    [$from, $to] = match ($state) {
                        'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
                        'last_90' => [now()->subDays(89), now()],
                        'this_year' => [now()->startOfYear(), now()],
                        'custom' => [null, null],
                        default => [now()->startOfMonth(), now()],
                    };
                    if ($from) {
                        $set('from', $from->toDateString());
                        $set('to', $to->toDateString());
                    }
                }),
            DatePicker::make('from')->default(now()->startOfMonth()->toDateString())->maxDate(fn ($get) => $get('to'))
                ->afterStateUpdated(fn (Set $set) => $set('range', 'custom')),
            DatePicker::make('to')->default(now()->toDateString())->minDate(fn ($get) => $get('from'))
                ->afterStateUpdated(fn (Set $set) => $set('range', 'custom')),
        ])->columns(3);
    }

    public function getWidgets(): array
    {
        return [
            ReportStats::class,
            CollectedByWeekChart::class,
            CollectedByWeekTable::class,
            ServicesTable::class,
            TechniciansTable::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 2;
    }
}
