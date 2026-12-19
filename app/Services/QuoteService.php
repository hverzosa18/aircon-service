<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Quote;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class QuoteService
{
    public function __construct(private PricingEngine $pricing, private SmsSender $sms, private ReminderService $reminders) {}

    /** Turn an inquiry into a draft quote, freezing today's prices as a snapshot. */
    public function createFromInquiry(Inquiry $inquiry): Quote
    {
        return DB::transaction(function () use ($inquiry) {
            $result = $this->pricing->estimate(
                $inquiry->items->map->only(['service_type_id', 'unit_type_id', 'horsepower', 'quantity'])->all(),
                $inquiry->travel_zone_id,
                $inquiry->promo_code,
                $inquiry->customer,
            );

            $quote = Quote::create([
                'inquiry_id' => $inquiry->id,
                'customer_id' => $inquiry->customer_id,
                'travel_zone_id' => $inquiry->travel_zone_id,
                'promo_code' => $inquiry->promo_code,
                'has_diagnostic' => $result->hasDiagnostic,
                'notes' => $result->hasDiagnostic
                    ? 'Repair items show the diagnostic fee only. Parts and labor are quoted on site and need your approval before work starts.'
                    : null,
            ]);

            foreach ($result->lines as $i => $line) {
                $quote->lines()->create([...$line, 'sort' => $i]);
            }

            $quote->refreshTotals();
            $inquiry->update(['status' => 'quoted']);

            return $quote;
        });
    }

    public function send(Quote $quote): void
    {
        $quote->update(['status' => 'sent', 'sent_at' => now()]);

        $this->sms->send(
            $quote->customer->phone,
            sprintf(
                'Hi %s, your aircon service quote %s is PHP %s.%s View it and pick your slot: %s',
                strtok($quote->customer->name, ' '),
                $quote->number,
                number_format((float) $quote->total, 2),
                $quote->has_diagnostic ? ' Repair parts/labor are quoted on site.' : '',
                $quote->publicUrl(),
            ),
            $quote,
        );
    }

    /** Book an accepted quote into a slot with a technician and send the SMS confirmation. */
    public function book(Quote $quote, string $date, string $slot, ?int $technicianId, bool $sendSms = true, string $bookedBy = 'admin'): JobOrder
    {
        $job = DB::transaction(function () use ($quote, $date, $slot, $technicianId, $bookedBy) {
            if ($quote->jobOrder()->exists()) {
                throw new \RuntimeException('This quote is already booked.');
            }

            $job = JobOrder::create([
                'status' => 'scheduled',
                'booked_by' => $bookedBy,
                'quote_id' => $quote->id,
                'customer_id' => $quote->customer_id,
                'technician_id' => $technicianId,
                'scheduled_date' => $date,
                'slot' => $slot,
                'address' => $quote->inquiry?->address ?? $quote->customer->address,
                'quoted_total' => $quote->total,
            ]);

            $quote->update(['status' => 'accepted']);
            $quote->inquiry?->update(['status' => 'booked']);
            $this->reminders->markBooked($quote->customer);

            return $job;
        });

        if ($sendSms) {
            $this->sendConfirmation($job);
        }

        return $job;
    }

    public function sendConfirmation(JobOrder $job): void
    {
        $job->loadMissing('customer', 'technician');

        $sent = $this->sms->send(
            $job->customer->phone,
            sprintf(
                'Booking confirmed: %s on %s, %s.%s Ref %s. Total PHP %s.',
                'Aircon service',
                Carbon::parse($job->scheduled_date)->format('D, M j'),
                Inquiry::SLOTS[$job->slot] ?? $job->slot,
                $job->technician ? " Technician: {$job->technician->name}." : '',
                $job->number,
                number_format((float) $job->quoted_total, 2),
            ),
            $job,
        );

        if ($sent) {
            $job->update(['confirmation_sent_at' => now()]);
        }
    }
}
