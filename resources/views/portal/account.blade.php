<x-layouts.site :title="'My account · '.config('business.name')">
    <x-site-header />
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-muted-foreground">{{ $customer->phone }}</p>
                <h1 class="text-3xl font-bold">Hi, {{ strtok($customer->name, ' ') }}</h1>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('home', ['repeat' => 1]) }}#estimate" class="btn-accent">Book a service</a>
                <form method="POST" action="{{ route('portal.logout') }}">@csrf<button class="btn-ghost">Sign out</button></form>
            </div>
        </div>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-green-50 p-3 text-sm font-medium text-success" role="status">{{ session('status') }}</p>
        @endif

        @if ($openQuotes->isNotEmpty())
            <section class="mt-10" aria-labelledby="quotes-heading">
                <h2 id="quotes-heading" class="text-xl font-semibold">Quotes waiting for you</h2>
                <ul class="mt-4 space-y-3">
                    @foreach ($openQuotes as $quote)
                        <li class="card flex flex-wrap items-center justify-between gap-3 p-4">
                            <div>
                                <p class="font-mono text-sm font-semibold">{{ $quote->number }}</p>
                                <p class="font-heading text-lg font-semibold text-foreground tabular-nums">₱{{ number_format($quote->total, 2) }}</p>
                            </div>
                            <a href="{{ $quote->publicUrl() }}" class="btn-primary">View and book</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-10" aria-labelledby="upcoming-heading">
            <h2 id="upcoming-heading" class="text-xl font-semibold">Upcoming</h2>
            @forelse ($upcoming as $job)
                @php($deposit = $job->payments->where('kind', 'deposit')->sortByDesc('id')->first())
                <div class="card mt-4 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-heading text-lg font-semibold text-foreground">{{ $job->scheduled_date->format('l, F j') }}</p>
                            <p class="text-muted-foreground">{{ \App\Models\Inquiry::SLOTS[$job->slot] ?? $job->slot }}{{ $job->technician ? ' · '.$job->technician->name : '' }}</p>
                            <p class="mt-1 font-mono text-sm">{{ $job->number }}</p>
                        </div>
                        <x-job-status :status="$job->status" />
                    </div>
                    @if ($deposit?->status === 'paid')
                        <p class="mt-3 text-sm font-medium text-success">Deposit of ₱{{ number_format($deposit->amount, 2) }} paid</p>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($deposit?->status === 'pending')
                            <a href="{{ route('payments.show', $deposit->token) }}" class="btn-accent">Pay ₱{{ number_format($deposit->amount, 2) }} deposit</a>
                        @endif
                        @if ($job->quote && $job->status === 'scheduled')
                            <a href="{{ $job->quote->publicUrl() }}" class="btn-ghost">Reschedule or cancel</a>
                        @endif
                    </div>
                </div>
            @empty
                <p class="mt-3 text-muted-foreground">Nothing booked right now.</p>
            @endforelse
        </section>

        <section class="mt-10" aria-labelledby="past-heading">
            <h2 id="past-heading" class="text-xl font-semibold">Past services</h2>
            @forelse ($past as $job)
                <div class="card mt-3 flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-semibold">{{ $job->completed_at?->format('M j, Y') ?? $job->scheduled_date->format('M j, Y') }}</p>
                        <p class="text-sm text-muted-foreground">
                            <span class="font-mono">{{ $job->number }}</span> ·
                            @if ($job->status === 'cancelled') Cancelled @else ₱{{ number_format($job->amountDue(), 2) }} @endif
                        </p>
                    </div>
                    @if ($job->receipt_number)
                        <a href="{{ $job->receiptUrl() }}" class="btn-ghost">Receipt</a>
                    @endif
                </div>
            @empty
                <p class="mt-3 text-muted-foreground">No completed services yet.</p>
            @endforelse
        </section>

        <section class="card mt-10 p-5" aria-labelledby="reminders-heading">
            <h2 id="reminders-heading" class="text-xl font-semibold">Cleaning reminders</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                @if ($customer->reminders_opt_out)
                    Reminders are off.
                @elseif ($reminder)
                    Next reminder: <span class="font-semibold text-ink">{{ $reminder->due_on->format('F j, Y') }}</span>.
                @else
                    We'll text you {{ $interval }} months after your next cleaning.
                @endif
            </p>
            <form method="POST" action="{{ route('portal.reminders') }}" class="mt-4 grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                @csrf
                <div>
                    <label for="reminders" class="field-label">Reminders</label>
                    <select id="reminders" name="reminders" class="field">
                        <option value="on" @selected(! $customer->reminders_opt_out)>On</option>
                        <option value="off" @selected($customer->reminders_opt_out)>Off</option>
                    </select>
                </div>
                <div>
                    <label for="interval" class="field-label">Remind me every</label>
                    <select id="interval" name="interval" class="field">
                        @foreach ([3, 4, 5, 6] as $months)
                            <option value="{{ $months }}" @selected($interval === $months)>{{ $months }} months</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn-primary">Save</button>
            </form>
        </section>
    </main>
</x-layouts.site>
