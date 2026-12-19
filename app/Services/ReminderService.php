<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\JobOrder;
use App\Models\Reminder;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\URL;

/** Cleaning reminders: one pending reminder per customer, due N months after their last cleaning. */
class ReminderService
{
    public function __construct(private SmsSender $sms) {}

    public function intervalFor(Customer $customer): int
    {
        return $customer->reminder_interval_months ?: (int) config('business.cleaning_reminder_months', 4);
    }

    public function scheduleAfter(JobOrder $job): ?Reminder
    {
        $customer = $job->customer;

        if ($customer->reminders_opt_out || ! $job->includesCleaning()) {
            return null;
        }

        $customer->reminders()->whereIn('status', ['pending', 'sent'])->update(['status' => 'cancelled']);

        return $customer->reminders()->create([
            'job_order_id' => $job->id,
            'due_on' => ($job->completed_at ?? now())->copy()->addMonthsNoOverflow($this->intervalFor($customer))->toDateString(),
        ]);
    }

    /** Send every reminder that is due. Returns how many were sent. */
    public function sendDue(): int
    {
        $sent = 0;

        Reminder::with('customer')
            ->where('status', 'pending')
            ->whereDate('due_on', '<=', today())
            ->each(function (Reminder $reminder) use (&$sent) {
                $customer = $reminder->customer;

                if ($customer->reminders_opt_out) {
                    $reminder->update(['status' => 'cancelled']);

                    return;
                }

                $ok = $this->sms->send(
                    $customer->phone,
                    sprintf(
                        'Hi %s, it has been %d months since your aircon cleaning. Regular cleaning keeps it cold and saves power. Book again: %s',
                        strtok($customer->name, ' '),
                        $this->intervalFor($customer),
                        $this->rebookUrl($customer),
                    ),
                    $reminder,
                );

                if ($ok) {
                    $reminder->update(['status' => 'sent', 'sent_at' => now()]);
                    $sent++;
                }
            });

        return $sent;
    }

    /** A signed, expiring link that signs the customer into the portal and opens a pre-filled booking form. */
    public function rebookUrl(Customer $customer): string
    {
        return URL::temporarySignedRoute('portal.link', now()->addDays(14), ['customer' => $customer->id, 'to' => 'rebook']);
    }

    public function markBooked(Customer $customer): void
    {
        $customer->reminders()->where('status', 'sent')->update(['status' => 'booked']);
    }
}
