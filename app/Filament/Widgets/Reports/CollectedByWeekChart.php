<?php

namespace App\Filament\Widgets\Reports;

use App\Services\ReportData;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** One series, so no legend; the weekly table below is its table view. */
class CollectedByWeekChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Collected per week';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 1;

    public function getDescription(): ?string
    {
        $weeks = ReportData::fromFilters($this->pageFilters)->weekly();
        $best = $weeks->sortByDesc('amount')->first();

        return $best && $best['amount'] > 0
            ? 'Best week: '.$best['label'].' (₱'.number_format($best['amount']).')'
            : 'Nothing collected in this period yet';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $weeks = ReportData::fromFilters($this->pageFilters)->weekly();

        return [
            'labels' => $weeks->map(fn ($w) => 'Week of '.$w['label'])->all(),
            'datasets' => [[
                'label' => 'Collected',
                'data' => $weeks->pluck('amount')->all(),
                // #2563EB passes the palette checks on both the light and dark panel surfaces.
                'backgroundColor' => '#2563EB',
                'hoverBackgroundColor' => '#1E40AF',
                'borderRadius' => 4,
                'borderSkipped' => 'bottom',
                'maxBarThickness' => 28,
            ]],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
        {
            plugins: {
                legend: { display: false },
                tooltip: {
                    displayColors: false,
                    callbacks: {
                        label: (ctx) => '₱' + Number(ctx.parsed.y).toLocaleString('en-PH', { minimumFractionDigits: 2 }),
                    },
                },
            },
            scales: {
                x: { grid: { display: false }, ticks: { callback: function (value) { return this.getLabelForValue(value).replace('Week of ', ''); } } },
                y: { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(148, 163, 184, 0.18)' }, ticks: { maxTicksLimit: 5, precision: 0, callback: (v) => '₱' + Number(v).toLocaleString('en-PH') } },
            },
        }
        JS);
    }
}
