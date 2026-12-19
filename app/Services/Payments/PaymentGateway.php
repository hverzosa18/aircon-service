<?php

namespace App\Services\Payments;

use App\Models\Payment;

interface PaymentGateway
{
    /** Start an online checkout. Returns [provider reference, checkout URL]. */
    public function createCheckout(Payment $payment, string $description, string $successUrl, string $cancelUrl): array;

    /** Refund a paid payment in full. Returns the provider's refund reference. */
    public function refund(Payment $payment, string $note): string;
}
