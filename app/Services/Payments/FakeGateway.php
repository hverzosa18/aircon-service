<?php

namespace App\Services\Payments;

use App\Models\Payment;

/** Local stand-in for PayMongo: a page where you can simulate paying. Never enabled in production. */
class FakeGateway implements PaymentGateway
{
    public function createCheckout(Payment $payment, string $description, string $successUrl, string $cancelUrl): array
    {
        return ['fake_'.$payment->token, route('payments.fake', $payment->token)];
    }
}
