<?php

namespace App\Filament\Resources\Reminders;

use App\Filament\Resources\Reminders\Pages\ListReminders;
use App\Models\Reminder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ReminderResource extends Resource
{
    protected static ?string $model = Reminder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Cleaning reminders';

    protected static ?string $modelLabel = 'cleaning reminder';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_on')
            ->columns([
                TextColumn::make('due_on')->label('Due')->date()->sortable(),
                TextColumn::make('customer.name')->searchable()->description(fn (Reminder $r) => $r->customer->phone),
                TextColumn::make('jobOrder.number')->label('After job')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Reminder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'pending' => 'info', 'sent' => 'warning', 'booked' => 'success', default => 'gray' }),
                TextColumn::make('sent_at')->label('Sent')->since()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(Reminder::STATUSES)->default('pending')])
            ->recordActions([
                Action::make('cancel')->label('Cancel')->color('gray')->requiresConfirmation()
                    ->visible(fn (Reminder $r) => in_array($r->status, ['pending', 'sent'], true))
                    ->action(fn (Reminder $r) => $r->update(['status' => 'cancelled'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReminders::route('/')];
    }
}
