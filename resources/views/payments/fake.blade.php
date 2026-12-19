<x-layouts.site title="Test checkout">
    <main class="mx-auto max-w-md px-4 py-12">
        <div class="card p-6">
            <p class="rounded-lg bg-orange-50 p-3 text-sm font-semibold text-accent" role="note">Test checkout: no real money moves. Set PAYMENTS_DRIVER=paymongo to take real payments.</p>
            <h1 class="mt-5 text-2xl font-bold">Pay deposit</h1>
            <p class="mt-1 text-muted-foreground">Job {{ $payment->jobOrder->number }}</p>
            <p class="mt-4 font-heading text-4xl font-bold text-foreground tabular-nums">₱{{ number_format($payment->amount, 2) }}</p>
            @if ($payment->status === 'paid')
                <p class="mt-4 font-semibold text-success">Already paid.</p>
            @else
                <form method="POST" action="{{ route('payments.fake.pay', $payment->token) }}" class="mt-6 space-y-3">
                    @csrf
                    <fieldset>
                        <legend class="field-label">Pay with</legend>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach (['gcash' => 'GCash', 'paymaya' => 'Maya', 'card' => 'Card'] as $value => $label)
                                <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-sm font-semibold hover:bg-muted has-checked:border-primary has-checked:bg-primary has-checked:text-white">
                                    <input type="radio" name="method" value="{{ $value }}" class="sr-only" @checked($loop->first)> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <button class="btn-accent w-full">Simulate successful payment</button>
                </form>
            @endif
            <a href="{{ $payment->jobOrder->quote?->publicUrl() ?? route('home') }}" class="mt-3 inline-flex min-h-11 w-full items-center justify-center text-sm font-semibold text-muted-foreground">Cancel</a>
        </div>
    </main>
</x-layouts.site>
