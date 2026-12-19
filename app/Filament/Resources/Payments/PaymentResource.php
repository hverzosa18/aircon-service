<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Online deposits, for reconciling against the PayMongo dashboard. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Online payments';

    protected static ?string $modelLabel = 'online payment';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Payment $r) => JobOrderResource::getUrl('edit', ['record' => $r->job_order_id]))
            ->columns([
                TextColumn::make('created_at')->label('Created')->dateTime('M j, g:i A')->sortable(),
                TextColumn::make('jobOrder.number')->label('Job')->fontFamily('mono')->searchable(),
                TextColumn::make('jobOrder.customer.name')->label('Customer'),
                TextColumn::make('kind')->formatStateUsing(fn ($state) => ucfirst($state)),
                TextColumn::make('amount')->money('PHP')->sortable(),
                TextColumn::make('method')->placeholder('—')->formatStateUsing(fn ($state, Payment $record) => $record->methodLabel()),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Payment::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'paid' => 'success', 'pending' => 'warning', 'failed' => 'danger', default => 'gray' }),
                TextColumn::make('provider_reference')->label('Reference')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('status')->options(Payment::STATUSES)]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
