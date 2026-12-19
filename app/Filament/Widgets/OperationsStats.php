<?php

namespace App\Filament\Widgets;

use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Quote;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationsStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $collected = JobOrder::where('status', 'completed')
            ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('amount_paid');

        return [
            Stat::make('New inquiries', Inquiry::where('status', 'new')->count())
                ->description('Waiting for a quote'),
            Stat::make('Quotes awaiting reply', Quote::where('status', 'sent')->count())
                ->description('Sent, not yet booked'),
            Stat::make('Jobs today', JobOrder::whereDate('scheduled_date', today())->whereIn('status', ['scheduled', 'in_progress'])->count())
                ->description(JobOrder::whereDate('scheduled_date', '>', today())->where('status', 'scheduled')->count().' upcoming'),
            Stat::make('Collected this month', '₱'.number_format((float) $collected, 2))
                ->description(now()->format('F Y')),
        ];
    }
}
