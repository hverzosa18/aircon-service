<x-layouts.site :title="'Payment · '.config('business.name')">
    <x-site-header />
    <main class="mx-auto max-w-md px-4 py-12">
        <div class="card p-6 text-center" role="status">
            <p class="text-sm font-semibold text-muted-foreground">Job <span class="font-mono">{{ $payment->jobOrder->number }}</span></p>
            <p class="mt-2 font-heading text-3xl font-bold text-foreground tabular-nums">₱{{ number_format($payment->amount, 2) }}</p>
            @switch($payment->status)
                @case('paid')
                    <p class="mt-4 font-semibold text-success">Deposit received. Thank you!</p>
                    @break
                @case('refunded')
                    <p class="mt-4 font-semibold">This payment was refunded on {{ $payment->refunded_at?->format('M j, Y') }}.</p>
                    @break
                @case('pending')
                    @if (request()->boolean('paid'))
                        <p class="mt-4">Thanks! We're confirming your payment. You'll get an SMS once it clears.</p>
                    @else
                        <p class="mt-4 text-muted-foreground">This booking can no longer be paid online.</p>
                    @endif
                    @break
                @default
                    <p class="mt-4 text-muted-foreground">This payment link is no longer active.</p>
            @endswitch
            <p class="mt-6 text-sm text-muted-foreground">Questions? Call {{ config('business.phone') }}.</p>
        </div>
    </main>
</x-layouts.site>
