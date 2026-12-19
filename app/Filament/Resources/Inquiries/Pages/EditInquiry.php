<?php

namespace App\Filament\Resources\Inquiries\Pages;

use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Quotes\QuoteResource;
use App\Models\Inquiry;
use App\Services\PricingEngine;
use App\Services\QuoteService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditInquiry extends EditRecord
{
    protected static string $resource = InquiryResource::class;

    public static function refreshEstimate(Inquiry $inquiry): void
    {
        $inquiry->load('items', 'customer');
        $result = app(PricingEngine::class)->estimate(
            $inquiry->items->map->only(['service_type_id', 'unit_type_id', 'horsepower', 'quantity'])->all(),
            $inquiry->travel_zone_id,
            $inquiry->promo_code,
            $inquiry->customer,
        );
        $inquiry->update(['estimate_total' => $result->isEmpty() ? null : $result->total()]);
    }

    protected function afterSave(): void
    {
        static::refreshEstimate($this->record);
        $this->refreshFormData(['estimate_total']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createQuote')
                ->label('Create quote')
                ->icon(Heroicon::OutlinedDocumentText)
                ->visible(fn () => ! $this->record->quote)
                ->requiresConfirmation()
                ->modalDescription('Builds a draft quote from the current price tables. Prices are saved on the quote, so later price changes will not affect it.')
                ->action(function (QuoteService $quotes) {
                    $quote = $quotes->createFromInquiry($this->record);
                    $this->redirect(QuoteResource::getUrl('edit', ['record' => $quote]));
                }),
            Action::make('openQuote')
                ->label(fn () => 'Open quote '.$this->record->quote?->number)
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->visible(fn () => (bool) $this->record->quote)
                ->url(fn () => QuoteResource::getUrl('edit', ['record' => $this->record->quote])),
            DeleteAction::make(),
        ];
    }
}
