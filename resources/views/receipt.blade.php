<x-layouts.site :title="'Receipt '.$job->receipt_number.' · '.config('business.name')">
    <main class="mx-auto max-w-2xl px-4 py-8 print:max-w-none print:p-0">
        <div class="mb-4 flex justify-end print:hidden">
            <button type="button" onclick="window.print()" class="btn-ghost"><x-lucide name="printer" class="size-4" /> Print or save as PDF</button>
        </div>
        <article class="card p-6 sm:p-8 print:border-0" aria-labelledby="receipt-heading">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-border pb-5">
                <div class="flex items-center gap-2">
                    <span class="grid size-10 place-items-center rounded-lg bg-primary text-white"><x-lucide name="snowflake" /></span>
                    <div>
                        <p class="font-heading text-lg font-bold text-foreground">{{ config('business.name') }}</p>
                        <p class="text-sm text-muted-foreground">{{ config('business.phone') }}</p>
                    </div>
                </div>
                <div class="text-right">
                    <h1 id="receipt-heading" class="text-xl font-bold">Receipt</h1>
                    <p class="font-mono text-sm font-semibold">{{ $job->receipt_number }}</p>
                    <p class="text-sm text-muted-foreground">{{ $job->paid_at?->format('M j, Y g:i A') }}</p>
                </div>
            </header>

            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">Billed to</dt>
                    <dd class="font-semibold">{{ $job->customer->name }}</dd>
                    <dd>{{ $job->address }}</dd>
                </div>
                <div class="sm:text-right">
                    <dt class="text-muted-foreground">Job</dt>
                    <dd class="font-mono font-semibold">{{ $job->number }}</dd>
                    <dd>{{ $job->scheduled_date->format('M j, Y') }}{{ $job->technician ? ' · '.$job->technician->name : '' }}</dd>
                </div>
            </dl>

            <table class="mt-6 w-full text-sm">
                <caption class="sr-only">Charges</caption>
                <thead>
                    <tr class="border-b border-border text-left text-muted-foreground">
                        <th scope="col" class="py-2 font-semibold">Description</th>
                        <th scope="col" class="py-2 text-right font-semibold">Qty</th>
                        <th scope="col" class="py-2 text-right font-semibold">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($job->quote?->lines ?? [] as $line)
                        <tr class="border-b border-slate-100">
                            <td class="py-2 {{ $line->type === 'discount' ? 'text-success' : '' }}">{{ $line->description }}</td>
                            <td class="py-2 text-right tabular-nums">{{ rtrim(rtrim((string) $line->quantity, '0'), '.') }}</td>
                            <td class="py-2 text-right tabular-nums {{ $line->type === 'discount' ? 'text-success' : '' }}">{{ $line->amount < 0 ? '−' : '' }}₱{{ number_format(abs($line->amount), 2) }}</td>
                        </tr>
                    @endforeach
                    @if (! $job->quote)
                        <tr class="border-b border-slate-100"><td class="py-2">Service</td><td class="py-2 text-right">1</td><td class="py-2 text-right tabular-nums">₱{{ number_format($job->quoted_total, 2) }}</td></tr>
                    @endif
                    @foreach ($job->extras as $extra)
                        <tr class="border-b border-slate-100">
                            <td class="py-2">{{ $extra->description }} <span class="text-xs text-muted-foreground">(on-site, approved)</span></td>
                            <td class="py-2 text-right tabular-nums">{{ rtrim(rtrim((string) $extra->quantity, '0'), '.') }}</td>
                            <td class="py-2 text-right tabular-nums">₱{{ number_format($extra->amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="2" class="pt-4 pr-4 text-right font-heading font-semibold text-foreground">Total</th>
                        <td class="pt-4 text-right font-heading text-lg font-bold text-foreground tabular-nums">₱{{ number_format($job->amountDue(), 2) }}</td>
                    </tr>
                    @foreach ($job->payments->where('status', 'paid') as $payment)
                        <tr>
                            <th scope="row" colspan="2" class="pt-1 pr-4 text-right font-normal text-muted-foreground">Online {{ $payment->kind }} ({{ $payment->paid_at?->format('M j') }}{{ $payment->method ? ', '.$payment->methodLabel() : '' }})</th>
                            <td class="pt-1 text-right tabular-nums">₱{{ number_format($payment->amount, 2) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row" colspan="2" class="pt-1 pr-4 text-right font-normal text-muted-foreground">Paid on site via {{ \App\Models\JobOrder::PAYMENT_METHODS[$job->payment_method] ?? $job->payment_method }}</th>
                        <td class="pt-1 text-right tabular-nums">₱{{ number_format($job->amount_paid, 2) }}</td>
                    </tr>
                </tfoot>
            </table>

            @if ($signature)
                <div class="mt-8 max-w-xs">
                    <img src="{{ $signature }}" alt="Customer signature" class="h-20 w-auto">
                    <p class="border-t border-ink pt-1 text-sm">{{ $job->signed_by }}, confirming the job is done</p>
                </div>
            @endif

            <p class="mt-8 text-xs text-muted-foreground">This is an acknowledgement receipt for aircon service. Keep it for warranty claims. Thank you for your business.</p>
        </article>
    </main>
</x-layouts.site>
