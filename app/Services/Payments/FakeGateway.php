<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Str;

/** Local stand-in for PayMongo: a page where you can simulate paying. Never enabled in production. */
class FakeGateway implements PaymentGateway
{
    public function createCheckout(Payment $payment, string $description, string $successUrl, string $cancelUrl): array
    {
        return ['fake_'.$payment->token, route('payments.fake', $payment->token)];
    }

    public function refund(Payment $payment, string $note): string
    {
        return 'fake_ref_'.Str::lower(Str::random(10));
    }
}
