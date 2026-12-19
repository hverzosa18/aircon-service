<?php

namespace App\Services\Payments;

use App\Models\JobOrder;
use App\Models\Payment;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(private SmsSender $sms) {}

    public function depositsEnabled(): bool
    {
        return (float) config('business.deposit_percent') > 0;
    }

    public function gateway(): PaymentGateway
    {
        return match (config('services.payments.driver')) {
            'paymongo' => app(PaymongoGateway::class),
            default => app(FakeGateway::class),
        };
    }

    public function depositAmount(JobOrder $job): float
    {
        return round((float) $job->quoted_total * (float) config('business.deposit_percent') / 100);
    }

    /** Returns the open or paid deposit for the job, creating a checkout if there is none. */
    public function requestDeposit(JobOrder $job): ?Payment
    {
        if (! $this->depositsEnabled() || $this->depositAmount($job) <= 0) {
            return null;
        }

        $existing = $job->payments()->where('kind', 'deposit')->whereIn('status', ['pending', 'paid'])->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        $payment = $job->payments()->create([
            'kind' => 'deposit',
            'amount' => $this->depositAmount($job),
            'provider' => config('services.payments.driver', 'fake'),
        ]);

        $quoteUrl = $job->quote?->publicUrl() ?? route('home');
        [$reference, $url] = $this->gateway()->createCheckout(
            $payment,
            "Deposit for aircon service {$job->number}",
            $quoteUrl.'?paid=1',
            $quoteUrl,
        );

        $payment->update(['provider_reference' => $reference, 'checkout_url' => $url]);

        return $payment;
    }

    /** Idempotent: webhooks can arrive more than once. */
    public function markPaid(Payment $payment, ?string $method = null): void
    {
        $justPaid = DB::transaction(function () use ($payment, $method) {
            $payment = Payment::lockForUpdate()->find($payment->id);
            if ($payment->status === 'paid') {
                return false;
            }
            $payment->update(['status' => 'paid', 'paid_at' => now(), 'method' => $method ?? $payment->method]);

            return true;
        });

        if ($justPaid) {
            $job = $payment->jobOrder()->with('customer')->first();
            $this->sms->send(
                $job->customer->phone,
                sprintf('We received your PHP %s deposit for job %s. See you on %s!', number_format((float) $payment->amount, 2), $job->number, $job->scheduled_date->format('M j')),
                $payment,
            );
        }
    }
}
