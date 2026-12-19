<?php

namespace App\Filament\Resources\JobOrders\Pages;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\JobOrder;
use App\Models\Inquiry;
use App\Services\BookingChangeException;
use App\Services\BookingChanges;
use App\Services\BookingSlots;
use App\Services\JobService;
use App\Services\Payments\PaymentService;
use App\Services\QuoteService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditJobOrder extends EditRecord
{
    protected static string $resource = JobOrderResource::class;

    protected function afterSave(): void
    {
        $this->record->refresh()->refreshExtraTotal();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('confirm')
                ->label(fn () => $this->record->confirmation_sent_at ? 'Resend confirmation' : 'Send SMS confirmation')
                ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn () => $this->record->status === 'scheduled')
                ->action(function (QuoteService $quotes) {
                    $quotes->sendConfirmation($this->record);
                    Notification::make()->title('Confirmation sent')->success()->send();
                }),
            Action::make('requestDeposit')
                ->label('Ask for deposit')
                ->icon(Heroicon::OutlinedCreditCard)
                ->color('gray')
                ->visible(fn (PaymentService $payments) => $this->record->status === 'scheduled' && ! $payments->openDeposit($this->record))
                ->fillForm(fn () => ['amount' => round((float) $this->record->quoted_total * ((float) config('business.deposit_percent') ?: 20) / 100)])
                ->modalDescription('Texts the customer a link to pay online with GCash, Maya or card.')
                ->schema([
                    TextInput::make('amount')->label('Deposit')->numeric()->prefix('₱')->required()->minValue(1)
                        ->maxValue(fn () => (float) $this->record->quoted_total),
                ])
                ->action(function (array $data, PaymentService $payments) {
                    $payment = $payments->requestDeposit($this->record, (float) $data['amount']);
                    $payments->sendDepositLink($payment);
                    Notification::make()->title('Deposit link sent')->body(route('payments.show', $payment->token))->success()->send();
                }),
            Action::make('reschedule')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->visible(fn () => $this->record->status === 'scheduled')
                ->fillForm(fn () => ['scheduled_date' => $this->record->scheduled_date->toDateString(), 'slot' => $this->record->slot])
                ->modalDescription('The customer gets an SMS with the new date.')
                ->schema([
                    DatePicker::make('scheduled_date')->label('New date')->required()->minDate(today()),
                    Select::make('slot')->options(Inquiry::SLOTS)->required()
                        ->helperText(function ($get, BookingSlots $slots) {
                            $day = $slots->upcoming(60)->firstWhere('date', $get('scheduled_date'));
                            $left = $day['slots'][$get('slot')] ?? null;

                            return $left === 0 ? 'This slot is already full. You can still book it.' : null;
                        })->live(),
                ])
                ->action(function (array $data, BookingChanges $changes) {
                    $changes->reschedule($this->record, $data['scheduled_date'], $data['slot'], 'admin');
                    $this->record->refresh();
                    $this->refreshFormData(['scheduled_date', 'slot', 'confirmation_sent_at']);
                    Notification::make()->title('Job moved and customer notified')->success()->send();
                }),
            Action::make('cancelJob')
                ->label('Cancel job')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn () => $this->record->status === 'scheduled')
                ->modalHeading('Cancel this job?')
                ->modalDescription('The customer gets an SMS. Unpaid deposit links stop working.')
                ->schema(fn () => array_filter([
                    Textarea::make('reason')->rows(2)->maxLength(250),
                    $this->record->depositPaid() > 0
                        ? Toggle::make('refund')->label('Refund the ₱'.number_format($this->record->depositPaid(), 2).' deposit now')->default(true)
                        : null,
                ]))
                ->action(function (array $data, BookingChanges $changes, PaymentService $payments) {
                    try {
                        $changes->cancel($this->record, 'admin', $data['reason'] ?? null);
                    } catch (BookingChangeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $failed = null;
                    if ($data['refund'] ?? false) {
                        foreach ($this->record->payments()->where('status', 'paid')->get() as $payment) {
                            try {
                                $payments->refund($payment, 'Job cancelled: '.($data['reason'] ?? 'no reason given'));
                            } catch (\Throwable $e) {
                                report($e);
                                $failed = $e->getMessage();
                            }
                        }
                    }

                    $this->record->refresh();
                    $this->refreshFormData(['status']);
                    $failed
                        ? Notification::make()->title('Job cancelled, but the refund failed')->body($failed.' Use Refund deposit to try again or record it.')->warning()->persistent()->send()
                        : Notification::make()->title('Job cancelled')->success()->send();
                }),
            PaymentResource::refundAction('refundDeposit', fn () => $this->record->payments()->where('status', 'paid')->latest('id')->first())
                ->label('Refund deposit')
                ->visible(fn () => $this->record->status === 'cancelled' && $this->record->depositPaid() > 0)
                ->after(function () {
                    $this->record->refresh();
                    $this->refreshFormData(['status']);
                }),
            Action::make('complete')
                ->label('Complete and record payment')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn () => in_array($this->record->status, ['scheduled', 'in_progress']))
                ->fillForm(fn () => ['amount_paid' => $this->record->balanceDue(), 'payment_method' => 'cash'])
                ->modalDescription('Unapproved on-site charges are dropped. The customer gets a receipt link by SMS.')
                ->schema([
                    Select::make('payment_method')->options(JobOrder::PAYMENT_METHODS)->required(),
                    TextInput::make('amount_paid')->label('Amount collected on site')->numeric()->prefix('₱')->required()
                        ->helperText(fn () => $this->record->depositPaid() > 0 ? 'Online deposit of ₱'.number_format($this->record->depositPaid(), 2).' already paid.' : null),
                ])
                ->action(function (array $data, JobService $jobs) {
                    $jobs->complete($this->record, $data['payment_method'], (float) $data['amount_paid']);
                    $this->record->refresh();
                    $this->refreshFormData(['status', 'payment_method', 'amount_paid', 'paid_at']);
                    Notification::make()->title('Job completed')->success()->send();
                }),
            Action::make('receipt')
                ->label('Receipt')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => (bool) $this->record->receipt_number)
                ->url(fn () => $this->record->receiptUrl(), shouldOpenInNewTab: true),
            Action::make('openQuote')
                ->label('View quote')
                ->color('gray')
                ->visible(fn () => (bool) $this->record->quote)
                ->url(fn () => QuoteResource::getUrl('edit', ['record' => $this->record->quote])),
            DeleteAction::make(),
        ];
    }
}
