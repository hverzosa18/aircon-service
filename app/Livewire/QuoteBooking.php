<?php

namespace App\Livewire;

use App\Models\Inquiry;
use App\Models\Quote;
use App\Services\BookingSlots;
use App\Services\Payments\PaymentService;
use App\Services\QuoteService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class QuoteBooking extends Component
{
    #[Locked]
    public int $quoteId;

    public ?string $date = null;

    public ?string $period = null;

    public function mount(Quote $quote): void
    {
        $this->quoteId = $quote->id;
    }

    #[Computed]
    public function quote(): Quote
    {
        return Quote::with(['lines', 'customer', 'jobOrder.technician'])->findOrFail($this->quoteId);
    }

    #[Computed]
    public function days()
    {
        return app(BookingSlots::class)->upcoming();
    }

    public function pick(string $date, string $period): void
    {
        $this->date = $date;
        $this->period = $period;
        $this->resetErrorBag();
    }

    #[Computed]
    public function depositAmount(): ?float
    {
        $payments = app(PaymentService::class);

        return $payments->depositsEnabled()
            ? round((float) $this->quote->total * (float) config('business.deposit_percent') / 100)
            : null;
    }

    public function book(QuoteService $quotes, BookingSlots $slots, PaymentService $payments): void
    {
        $quote = $this->quote;

        if ($quote->jobOrder || ! in_array($quote->status, ['sent', 'draft'], true)) {
            return;
        }

        $this->validate([
            'date' => ['required', 'date'],
            'period' => ['required', 'in:'.implode(',', array_keys(Inquiry::SLOTS))],
        ], ['date.required' => 'Pick a date and time slot.']);

        // Serialise bookings so two customers can't take the last spot at once.
        $booked = Cache::lock('booking-slots', 10)->block(5, function () use ($quote, $quotes, $slots) {
            if (! $slots->isAvailable($this->date, $this->period)) {
                return false;
            }

            $quotes->book($quote, $this->date, $this->period, null, true, 'customer');

            return true;
        });

        if (! $booked) {
            $this->addError('period', 'That slot was just taken. Please pick another one.');
            unset($this->days);

            return;
        }

        unset($this->quote, $this->days);

        // Send the customer straight to the deposit checkout if deposits are on.
        if ($payment = $payments->requestDeposit($this->quote->jobOrder)) {
            $this->redirect($payment->checkout_url);
        }
    }

    public function decline(): void
    {
        $quote = $this->quote;

        if (! $quote->jobOrder && $quote->status !== 'declined') {
            $quote->update(['status' => 'declined']);
            unset($this->quote);
        }
    }

    public function render()
    {
        return view('livewire.quote-booking');
    }
}
