<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Models\Inquiry;
use App\Models\JobOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TodaysJobs extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = "Today's jobs";

    public function table(Table $table): Table
    {
        return $table
            ->query(JobOrder::query()->with(['customer', 'technician'])
                ->whereDate('scheduled_date', today())
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->orderBy('slot', 'desc'))
            ->emptyStateHeading('No jobs scheduled today')
            ->recordUrl(fn (JobOrder $r) => JobOrderResource::getUrl('edit', ['record' => $r]))
            ->paginated(false)
            ->columns([
                TextColumn::make('slot')->formatStateUsing(fn ($state) => Inquiry::SLOTS[$state] ?? $state),
                TextColumn::make('number')->fontFamily('mono'),
                TextColumn::make('customer.name')->description(fn (JobOrder $r) => $r->address),
                TextColumn::make('customer.phone')->label('Phone'),
                TextColumn::make('technician.name')->placeholder('Unassigned'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => JobOrder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => JobOrderResource::statusColor($state)),
            ]);
    }
}
