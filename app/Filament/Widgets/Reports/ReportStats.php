<?php

namespace App\Filament\Widgets\Reports;

use App\Services\ReportData;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ReportStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $data = ReportData::fromFilters($this->pageFilters);
        $conversion = $data->conversion();

        return [
            Stat::make('Collected', '₱'.number_format($data->collected(), 2))
                ->description('₱'.number_format($data->collectedOnSite(), 2).' on site · ₱'.number_format($data->receivedOnline(), 2).' online'
                    .($data->refunded() > 0 ? ' · −₱'.number_format($data->refunded(), 2).' refunded' : '')),
            Stat::make('Jobs completed', $data->jobsCompleted()),
            Stat::make('Average job value', '₱'.number_format($data->averageJobValue(), 2))
                ->description('Quoted plus approved on-site charges'),
            Stat::make('Inquiries booked', $conversion['rate'].'%')
                ->description("{$conversion['booked']} of {$conversion['inquiries']} inquiries"),
        ];
    }
}
