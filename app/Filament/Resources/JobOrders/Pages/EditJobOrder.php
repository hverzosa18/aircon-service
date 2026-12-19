<?php

namespace App\Filament\Resources\JobOrders\Pages;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\JobOrder;
use App\Services\JobService;
use App\Services\QuoteService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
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
