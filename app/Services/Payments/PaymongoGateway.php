<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;

/**
 * PayMongo Checkout Sessions (GCash, Maya, cards).
 * https://developers.paymongo.com/reference/create-a-checkout
 */
class PaymongoGateway implements PaymentGateway
{
    public function createCheckout(Payment $payment, string $description, string $successUrl, string $cancelUrl): array
    {
        $response = Http::withBasicAuth((string) config('services.payments.paymongo_secret_key'), '')
            ->acceptJson()
            ->timeout(20)
            ->post('https://api.paymongo.com/v1/checkout_sessions', [
                'data' => ['attributes' => [
                    'line_items' => [[
                        'name' => $description,
                        'amount' => (int) round((float) $payment->amount * 100), // centavos
                        'currency' => 'PHP',
                        'quantity' => 1,
                    ]],
                    'payment_method_types' => config('services.payments.paymongo_methods'),
                    'reference_number' => $payment->token,
                    'description' => $description,
                    'success_url' => $successUrl,
                    'cancel_url' => $cancelUrl,
                    'send_email_receipt' => false,
                    'show_line_items' => true,
                ]],
            ])
            ->throw()
            ->json('data');

        return [$response['id'], $response['attributes']['checkout_url']];
    }

    /** https://developers.paymongo.com/reference/create-a-refund */
    public function refund(Payment $payment, string $note): string
    {
        if (! $payment->provider_payment_id) {
            throw new \RuntimeException('PayMongo payment ID is missing, so this payment cannot be refunded automatically. Refund it in the PayMongo dashboard and record it here.');
        }

        return Http::withBasicAuth((string) config('services.payments.paymongo_secret_key'), '')
            ->acceptJson()
            ->timeout(20)
            ->post('https://api.paymongo.com/refunds', [
                'data' => ['attributes' => [
                    'amount' => (int) round((float) $payment->amount * 100),
                    'payment_id' => $payment->provider_payment_id,
                    'reason' => 'requested_by_customer',
                    'notes' => mb_substr($note, 0, 255),
                ]],
            ])
            ->throw()
            ->json('data.id');
    }

    /** Checks the Paymongo-Signature header: t=<timestamp>,te=<test sig>,li=<live sig>. */
    public static function verifySignature(string $header, string $payload, string $secret, int $toleranceSeconds = 300): bool
    {
        $parts = collect(explode(',', $header))
            ->mapWithKeys(function ($part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

                return [$key => $value];
            });

        $timestamp = (int) $parts->get('t');
        $signature = $parts->get('li') ?: $parts->get('te');

        if (! $timestamp || ! $signature || abs(time() - $timestamp) > $toleranceSeconds || $secret === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$payload, $secret), $signature);
    }
}
