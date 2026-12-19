<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use BackedEnum;
use App\Services\Payments\PaymentService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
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

    public static function getNavigationBadge(): ?string
    {
        $due = PaymentService::refundsDueQuery()->count();

        return $due ? (string) $due : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Refunds due on cancelled jobs';
    }

    /** Refund modal used here and on the job order page. $payment resolves the payment to refund. */
    public static function refundAction(string $name, ?Closure $payment = null): Action
    {
        // On the payments table $record is the payment; on the job page it is the job, so $payment picks the deposit.
        $resolve = fn ($record): ?Payment => $payment ? $payment() : $record;

        return Action::make($name)
            ->label('Refund')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->modalHeading(fn ($record) => 'Refund ₱'.number_format((float) $resolve($record)?->amount, 2))
            ->modalDescription('The customer gets an SMS once the refund is recorded.')
            ->schema([
                Radio::make('how')->label('How')
                    ->options([
                        'gateway' => 'Refund it online now (back to their GCash, Maya or card)',
                        'manual' => 'I already refunded it another way, just record it',
                    ])
                    ->default('gateway')->required()->live(),
                TextInput::make('reference')->label('Refund reference')
                    ->helperText('For example the GCash reference number, or the refund ID from the PayMongo dashboard.')
                    ->visible(fn (Get $get) => $get('how') === 'manual')
                    ->required(fn (Get $get) => $get('how') === 'manual')->maxLength(100),
                TextInput::make('note')->label('Note')->maxLength(250)->default('Booking cancelled'),
            ])
            ->action(function (array $data, $record, PaymentService $payments) use ($resolve) {
                $target = $resolve($record);
                try {
                    $payments->refund($target, $data['note'] ?: 'Refund', $data['how'] === 'manual' ? $data['reference'] : null);
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('Refund failed')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }
                Notification::make()->title('Refund recorded')->success()->send();
            });
    }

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
                    ->color(fn ($state) => match ($state) { 'paid' => 'success', 'pending' => 'warning', 'failed' => 'danger', 'refunded' => 'info', default => 'gray' })
                    ->description(fn (Payment $record) => $record->status === 'paid' && $record->jobOrder->status === 'cancelled' ? 'Refund due' : ($record->refund_reference ? 'Ref '.$record->refund_reference : null)),
                TextColumn::make('provider_reference')->label('Reference')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('refund_due')->label('Refund due')->toggle()
                    ->query(fn (Builder $query) => $query->where('status', 'paid')->whereHas('jobOrder', fn ($q) => $q->where('status', 'cancelled'))),
                SelectFilter::make('status')->options(Payment::STATUSES),
            ])
            ->recordActions([
                static::refundAction('refund')->visible(fn (Payment $record) => $record->status === 'paid'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
