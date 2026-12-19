<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymongoGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    /** Stable link sent by SMS: goes to checkout while unpaid, otherwise shows where the payment stands. */
    public function show(Request $request, Payment $payment)
    {
        $payment->load('jobOrder');

        if ($payment->status === 'pending' && $payment->checkout_url && ! $request->boolean('paid') && $payment->jobOrder->status === 'scheduled') {
            return redirect()->away($payment->checkout_url);
        }

        return view('payments.show', ['payment' => $payment]);
    }

    /** Local-only checkout page for the fake gateway. */
    public function fake(Payment $payment)
    {
        abort_unless($this->fakeAllowed($payment), 404);

        return view('payments.fake', ['payment' => $payment->load('jobOrder.quote')]);
    }

    public function fakePay(Request $request, Payment $payment, PaymentService $payments)
    {
        abort_unless($this->fakeAllowed($payment), 404);

        $method = $request->validate(['method' => ['required', 'in:gcash,paymaya,card']])['method'];
        $payments->markPaid($payment, $method);

        return redirect()->to(($payment->jobOrder->quote?->publicUrl() ?? route('payments.show', $payment->token)).'?paid=1');
    }

    private function fakeAllowed(Payment $payment): bool
    {
        return $payment->provider === 'fake' && ! app()->isProduction();
    }

    public function paymongoWebhook(Request $request, PaymentService $payments)
    {
        $payload = $request->getContent();

        if (! PaymongoGateway::verifySignature((string) $request->header('Paymongo-Signature'), $payload, (string) config('services.payments.paymongo_webhook_secret'))) {
            Log::warning('PayMongo webhook rejected: bad signature');
            abort(400);
        }

        $event = $request->json('data.attributes');

        if (($event['type'] ?? null) === 'checkout_session.payment.paid') {
            $session = $event['data'] ?? [];
            $payment = Payment::where('provider', 'paymongo')
                ->where(fn ($q) => $q->where('provider_reference', $session['id'] ?? '-')
                    ->orWhere('token', $session['attributes']['reference_number'] ?? '-'))
                ->first();

            if ($payment) {
                $method = data_get($session, 'attributes.payments.0.attributes.source.type')
                    ?? data_get($session, 'attributes.payment_method_used');
                $payments->markPaid($payment, $method, data_get($session, 'attributes.payments.0.id'));
            }
        }

        return response()->noContent();
    }
}
