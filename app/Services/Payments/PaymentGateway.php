<?php

namespace App\Services\Payments;

use App\Models\Payment;

interface PaymentGateway
{
    /** Start an online checkout. Returns [provider reference, checkout URL]. */
    public function createCheckout(Payment $payment, string $description, string $successUrl, string $cancelUrl): array;
}
