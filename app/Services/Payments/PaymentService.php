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

    public function gateway(?string $provider = null): PaymentGateway
    {
        return match ($provider ?? config('services.payments.driver')) {
            'paymongo' => app(PaymongoGateway::class),
            default => app(FakeGateway::class),
        };
    }

    public function depositAmount(JobOrder $job): float
    {
        return round((float) $job->quoted_total * (float) config('business.deposit_percent') / 100);
    }

    /** The deposit that is waiting for payment or already paid, if any. */
    public function openDeposit(JobOrder $job): ?Payment
    {
        return $job->payments()->where('kind', 'deposit')->whereIn('status', ['pending', 'paid'])->latest('id')->first();
    }

    /**
     * Returns the open or paid deposit for the job, creating a checkout if there is none.
     * Without an amount, uses the shop's deposit percent (customer self-booking).
     */
    public function requestDeposit(JobOrder $job, ?float $amount = null): ?Payment
    {
        $amount ??= $this->depositsEnabled() ? $this->depositAmount($job) : 0;

        if ($amount <= 0 || $job->status !== 'scheduled') {
            return null;
        }

        if ($existing = $this->openDeposit($job)) {
            return $existing;
        }

        $payment = $job->payments()->create([
            'kind' => 'deposit',
            'amount' => round($amount, 2),
            'provider' => config('services.payments.driver', 'fake'),
        ]);

        $returnUrl = $job->quote ? $job->quote->publicUrl() : route('payments.show', $payment->token);
        [$reference, $url] = $this->gateway()->createCheckout(
            $payment,
            "Deposit for aircon service {$job->number}",
            $returnUrl.'?paid=1',
            $returnUrl,
        );

        $payment->update(['provider_reference' => $reference, 'checkout_url' => $url]);

        return $payment;
    }

    /** Texts the customer a link to pay a deposit. */
    public function sendDepositLink(Payment $payment): bool
    {
        $job = $payment->jobOrder()->with('customer')->first();

        return $this->sms->send(
            $job->customer->phone,
            sprintf(
                'Please pay a PHP %s deposit to secure your aircon service on %s (%s). Pay with GCash, Maya or card: %s',
                number_format((float) $payment->amount, 2),
                $job->scheduled_date->format('M j'),
                $job->number,
                route('payments.show', $payment->token),
            ),
            $payment,
        );
    }

    /** Idempotent: webhooks can arrive more than once. */
    public function markPaid(Payment $payment, ?string $method = null, ?string $providerPaymentId = null): void
    {
        $justPaid = DB::transaction(function () use ($payment, $method, $providerPaymentId) {
            $payment = Payment::lockForUpdate()->find($payment->id);
            if (in_array($payment->status, ['paid', 'refunded'], true)) {
                return false;
            }
            // A checkout paid after the job was cancelled is still money received: it shows as a refund due.
            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'method' => $method ?? $payment->method,
                'provider_payment_id' => $providerPaymentId ?? $payment->provider_payment_id,
            ]);

            return true;
        });

        if ($justPaid) {
            $job = $payment->jobOrder()->with('customer')->first();
            $this->sms->send(
                $job->customer->phone,
                $job->status === 'cancelled'
                    ? sprintf('We received PHP %s for job %s, which is cancelled. We will refund it.', number_format((float) $payment->amount, 2), $job->number)
                    : sprintf('We received your PHP %s deposit for job %s. See you on %s!', number_format((float) $payment->amount, 2), $job->number, $job->scheduled_date->format('M j')),
                $payment,
            );
        }
    }

    /**
     * Refund a paid payment. Through the gateway by default; with $reference, records a refund
     * already made outside the app (for example in the PayMongo dashboard or by GCash transfer).
     */
    public function refund(Payment $payment, string $note, ?string $reference = null): Payment
    {
        $payment = DB::transaction(function () use ($payment, $note, $reference) {
            $payment = Payment::lockForUpdate()->find($payment->id);
            if ($payment->status !== 'paid') {
                throw new \RuntimeException('Only paid payments can be refunded.');
            }

            $reference ??= $this->gateway($payment->provider)->refund($payment, $note);

            $payment->update([
                'status' => 'refunded',
                'refunded_at' => now(),
                'refund_reference' => $reference,
                'refund_note' => mb_substr($note, 0, 250),
            ]);

            return $payment;
        });

        $job = $payment->jobOrder()->with('customer')->first();
        $this->sms->send(
            $job->customer->phone,
            sprintf('We refunded your PHP %s payment for job %s. It can take a few days to show in your account.', number_format((float) $payment->amount, 2), $job->number),
            $payment,
        );

        return $payment;
    }

    /** Paid online, but the job was cancelled. */
    public static function refundsDueQuery()
    {
        return Payment::where('status', 'paid')->whereHas('jobOrder', fn ($q) => $q->where('status', 'cancelled'));
    }
}
