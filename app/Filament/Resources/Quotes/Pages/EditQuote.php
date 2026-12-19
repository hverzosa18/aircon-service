<?php

namespace App\Filament\Resources\Quotes\Pages;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Inquiry;
use App\Models\Technician;
use App\Services\QuoteService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditQuote extends EditRecord
{
    protected static string $resource = QuoteResource::class;

    protected function afterSave(): void
    {
        $this->record->refreshTotals();
        $this->refreshFormData(['subtotal', 'travel_fee', 'discount_total', 'total']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('send')
                ->label(fn () => $this->record->sent_at ? 'Resend by SMS' : 'Send by SMS')
                ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->color('gray')
                ->visible(fn () => ! $this->record->jobOrder)
                ->requiresConfirmation()
                ->modalDescription(fn () => "Text the quote total (₱".number_format((float) $this->record->total, 2).") to {$this->record->customer->phone}. Save any changes first.")
                ->action(function (QuoteService $quotes) {
                    $quotes->send($this->record);
                    $this->refreshFormData(['status']);
                    Notification::make()->title('Quote sent')->success()->send();
                }),
            Action::make('book')
                ->label('Book job')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->visible(fn () => ! $this->record->jobOrder)
                ->modalHeading('Book this job')
                ->modalSubmitActionLabel('Book and confirm')
                ->fillForm(fn () => [
                    'date' => $this->record->inquiry?->preferred_date ?? today()->addDay(),
                    'slot' => $this->record->inquiry?->preferred_slot ?? 'morning',
                    'send_sms' => true,
                ])
                ->schema([
                    DatePicker::make('date')->required()->minDate(today()),
                    Select::make('slot')->options(Inquiry::SLOTS)->required(),
                    Select::make('technician_id')->label('Technician')
                        ->options(fn () => Technician::where('is_active', true)->pluck('name', 'id')),
                    Toggle::make('send_sms')->label('Send SMS confirmation to customer'),
                ])
                ->action(function (array $data, QuoteService $quotes) {
                    $job = $quotes->book($this->record, $data['date'], $data['slot'], $data['technician_id'] ?? null, (bool) $data['send_sms']);
                    Notification::make()->title("Job {$job->number} booked")->success()->send();
                    $this->redirect(JobOrderResource::getUrl('edit', ['record' => $job]));
                }),
            Action::make('openJob')
                ->label(fn () => 'Open job '.$this->record->jobOrder?->number)
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->color('gray')
                ->visible(fn () => (bool) $this->record->jobOrder)
                ->url(fn () => JobOrderResource::getUrl('edit', ['record' => $this->record->jobOrder])),
            DeleteAction::make()->visible(fn () => ! $this->record->jobOrder),
        ];
    }
}
