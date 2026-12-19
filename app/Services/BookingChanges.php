<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Rescheduling and cancelling booked jobs, by the customer (within the cutoff) or the office (any time). */
class BookingChanges
{
    public function __construct(private SmsSender $sms, private BookingSlots $slots) {}

    public function slotStart(JobOrder $job): Carbon
    {
        $time = Inquiry::SLOT_STARTS[$job->slot] ?? '08:00';

        return Carbon::parse($job->scheduled_date->toDateString().' '.$time, config('business.timezone'));
    }

    /** Customers can change a booking online until this many hours before the slot starts. */
    public function customerDeadline(JobOrder $job): Carbon
    {
        return $this->slotStart($job)->subHours((int) config('business.change_cutoff_hours', 24));
    }

    public function customerCanChange(JobOrder $job): bool
    {
        return $job->status === 'scheduled' && now()->lt($this->customerDeadline($job));
    }

    /**
     * Customers can only move to an open slot. The office may overbook.
     *
     * @throws BookingChangeException
     */
    public function reschedule(JobOrder $job, string $date, string $slot, string $by = 'admin'): JobOrder
    {
        if ($job->status !== 'scheduled') {
            throw new BookingChangeException('Only scheduled jobs can be moved.');
        }
        if ($by === 'customer' && ! $this->customerCanChange($job)) {
            throw new BookingChangeException('It is too close to your slot to change it online. Please call '.config('business.phone').'.');
        }
        if ($job->scheduled_date->toDateString() === $date && $job->slot === $slot) {
            return $job;
        }

        $moved = Cache::lock('booking-slots', 10)->block(5, function () use ($job, $date, $slot, $by) {
            if ($by === 'customer' && ! $this->slots->isAvailable($date, $slot)) {
                return false;
            }

            $job->update([
                'scheduled_date' => $date,
                'slot' => $slot,
                'reschedule_count' => $job->reschedule_count + 1,
                'confirmation_sent_at' => null,
            ]);

            return true;
        });

        if (! $moved) {
            throw new BookingChangeException('That slot was just taken. Please pick another one.');
        }

        $job->loadMissing('customer');
        $this->sms->send(
            $job->customer->phone,
            sprintf('Your aircon service %s is now on %s, %s.', $job->number, $job->scheduled_date->format('D, M j'), Inquiry::SLOTS[$slot] ?? $slot),
            $job,
        );

        return $job->fresh();
    }

    /** @throws BookingChangeException */
    public function cancel(JobOrder $job, string $by = 'admin', ?string $reason = null): JobOrder
    {
        if ($job->status !== 'scheduled') {
            throw new BookingChangeException($job->status === 'cancelled' ? 'This booking is already cancelled.' : 'Jobs that have started can no longer be cancelled.');
        }
        if ($by === 'customer' && ! $this->customerCanChange($job)) {
            throw new BookingChangeException('It is too close to your slot to cancel online. Please call '.config('business.phone').'.');
        }

        DB::transaction(function () use ($job, $by, $reason) {
            $job->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $by,
                'cancel_reason' => $reason ? mb_substr($reason, 0, 250) : null,
            ]);
            // Unpaid checkouts are dropped. A paid deposit stays "paid" until it is refunded.
            $job->payments()->where('status', 'pending')->update(['status' => 'cancelled']);
            $job->quote?->inquiry?->update(['status' => 'closed']);
        });

        $job->loadMissing('customer');
        $deposit = $job->depositPaid();
        $this->sms->send(
            $job->customer->phone,
            sprintf(
                'Your aircon service %s on %s has been cancelled.%s',
                $job->number,
                $job->scheduled_date->format('D, M j'),
                $deposit > 0 ? sprintf(' Your PHP %s deposit will be refunded.', number_format($deposit, 2)) : '',
            ),
            $job,
        );

        return $job->fresh();
    }
}
