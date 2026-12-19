@php($quote = $this->quote)
@php($job = $quote->jobOrder)
<div class="grid gap-8 lg:grid-cols-[1fr_20rem]">
    <section aria-labelledby="quote-heading">
        <p class="text-sm font-semibold text-muted-foreground">Quote <span class="font-mono">{{ $quote->number }}</span></p>
        <h1 id="quote-heading" class="mt-1 text-3xl font-bold">
            @if ($job) You're booked, {{ strtok($quote->customer->name, ' ') }}
            @elseif ($quote->status === 'declined') Quote declined
            @else Your quote, {{ strtok($quote->customer->name, ' ') }}
            @endif
        </h1>

        @if ($job)
            <div class="card mt-6 p-6" role="status">
                <div class="flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-green-50 text-success"><x-lucide name="check-circle" class="size-7" /></span>
                    <div>
                        <p class="font-heading text-xl font-semibold text-foreground">{{ $job->scheduled_date->format('l, F j') }}</p>
                        <p class="text-muted-foreground">{{ \App\Models\Inquiry::SLOTS[$job->slot] ?? $job->slot }}</p>
                        <dl class="mt-4 grid gap-1 text-sm">
                            <div class="flex gap-2"><dt class="text-muted-foreground">Job</dt><dd class="font-mono font-semibold">{{ $job->number }}</dd></div>
                            <div class="flex gap-2"><dt class="text-muted-foreground">Status</dt><dd class="font-semibold">{{ \App\Models\JobOrder::STATUSES[$job->status] }}</dd></div>
                            @if ($job->technician)
                                <div class="flex gap-2"><dt class="text-muted-foreground">Technician</dt><dd class="font-semibold">{{ $job->technician->name }}</dd></div>
                            @endif
                        </dl>
                        @php($deposit = $job->payments()->where('kind', 'deposit')->latest('id')->first())
                        @if ($deposit?->status === 'paid')
                            <p class="mt-4 flex items-center gap-2 text-sm font-semibold text-success"><x-lucide name="check" class="size-4" /> Deposit of ₱{{ number_format($deposit->amount, 2) }} received</p>
                        @elseif ($deposit?->status === 'pending' && $job->status !== 'completed')
                            @if (request()->boolean('paid'))
                                <p class="mt-4 text-sm" role="status">Thanks! We're confirming your payment. This page updates once it clears.</p>
                            @endif
                            <p class="mt-4 text-sm">A ₱{{ number_format($deposit->amount, 2) }} deposit secures your slot. The rest is paid after the job.</p>
                            <a href="{{ $deposit->checkout_url }}" class="btn-accent mt-3">Pay deposit with GCash, Maya or card</a>
                        @endif
                        @if ($job->status === 'completed' && $job->receipt_number)
                            <a href="{{ $job->receiptUrl() }}" class="btn-primary mt-5">View receipt</a>
                        @else
                            <p class="mt-4 text-sm text-muted-foreground">We sent a confirmation by SMS. To reschedule, call {{ config('business.phone') }}.</p>
                        @endif
                    </div>
                </div>
            </div>
        @elseif ($quote->status === 'declined')
            <p class="mt-4 text-muted-foreground">No problem. If you change your mind, call {{ config('business.phone') }} or send a new inquiry.</p>
            <a href="{{ route('home') }}#estimate" class="btn-ghost mt-6">New inquiry</a>
        @else
            <h2 class="mt-8 text-xl font-semibold">Pick a date and time</h2>
            <p class="mt-1 text-sm text-muted-foreground">Morning is 8am to 12nn, afternoon is 1pm to 5pm.</p>

            <div class="mt-5 grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Available slots">
                @forelse ($this->days as $day)
                    <div wire:key="day-{{ $day['date'] }}" class="card p-4">
                        <p class="font-heading font-semibold text-foreground">{{ $day['label'] }}</p>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            @foreach ($day['slots'] as $slotKey => $left)
                                @php($selected = $date === $day['date'] && $period === $slotKey)
                                <button type="button"
                                    role="radio"
                                    aria-checked="{{ $selected ? 'true' : 'false' }}"
                                    aria-label="{{ $day['label'] }}, {{ \App\Models\Inquiry::SLOTS[$slotKey] }}, {{ $left === 0 ? 'full' : $left.' left' }}"
                                    wire:click="pick('{{ $day['date'] }}', '{{ $slotKey }}')"
                                    @disabled($left === 0)
                                    class="flex min-h-11 cursor-pointer flex-col items-center justify-center rounded-lg border px-2 py-1.5 text-sm font-semibold transition-colors duration-150 disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-50 disabled:text-slate-400 {{ $selected ? 'border-primary bg-primary text-white' : 'border-slate-300 bg-white text-ink hover:bg-muted' }}">
                                    {{ ucfirst($slotKey) }}
                                    <span class="text-xs font-normal {{ $selected ? 'text-blue-100' : '' }}">{{ $left === 0 ? 'Full' : ($left === 1 ? '1 spot left' : 'Open') }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-muted-foreground">No open slots right now. Please call {{ config('business.phone') }}.</p>
                @endforelse
            </div>

            {{-- Mobile: keep the booking button in reach once a slot is picked --}}
            @if ($date && $period)
                <div class="h-24 lg:hidden" aria-hidden="true"></div>
                <div class="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-white px-4 py-3 shadow-[0_-4px_12px_rgba(15,23,42,0.08)] lg:hidden">
                    <div class="mx-auto flex max-w-xl items-center gap-3">
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="truncate font-semibold">{{ \Illuminate\Support\Carbon::parse($date)->format('D, M j') }}, {{ $period }}</p>
                            <p class="text-muted-foreground tabular-nums">₱{{ number_format($quote->total, 2) }}</p>
                        </div>
                        <button type="button" wire:click="book" class="btn-accent shrink-0" wire:loading.attr="disabled" wire:target="book">{{ $this->depositAmount ? 'Book and pay deposit' : 'Accept and book' }}</button>
                    </div>
                    @error('period') <p class="field-error mx-auto max-w-xl" role="alert">{{ $message }}</p> @enderror
                </div>
            @endif
        @endif
    </section>

    <aside aria-labelledby="summary-heading" class="lg:sticky lg:top-6 lg:self-start">
        <div class="card overflow-hidden">
            <div class="bg-primary px-5 py-4">
                <h2 id="summary-heading" class="font-heading text-lg font-semibold text-white">Quote summary</h2>
            </div>
            <div class="p-5">
                <ul class="space-y-3 text-sm">
                    @foreach ($quote->lines as $line)
                        <li class="flex justify-between gap-3">
                            <span class="{{ $line->type === 'discount' ? 'text-success' : '' }}">
                                {{ $line->description }}
                                @if ((float) $line->quantity != 1) <span class="text-muted-foreground">× {{ rtrim(rtrim((string) $line->quantity, '0'), '.') }}</span> @endif
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums {{ $line->type === 'discount' ? 'text-success' : '' }}">{{ $line->amount < 0 ? '−' : '' }}₱{{ number_format(abs($line->amount), 2) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4 flex items-baseline justify-between border-t border-border pt-4">
                    <span class="font-heading font-semibold text-foreground">Total</span>
                    <span class="font-heading text-2xl font-bold text-foreground tabular-nums">₱{{ number_format($quote->total, 2) }}</span>
                </div>
                @if ($quote->notes)
                    <p class="mt-4 flex gap-2 rounded-lg bg-orange-50 p-3 text-sm"><x-lucide name="info" class="mt-0.5 size-4 text-accent" /><span>{{ $quote->notes }}</span></p>
                @endif

                @if (! $job && $quote->status !== 'declined')
                    @error('date') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    @error('period') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    @if ($date && $period)
                        <p class="mt-4 text-sm">Selected: <span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($date)->format('D, M j') }}, {{ $period }}</span></p>
                    @endif
                    <button type="button" wire:click="book" class="btn-accent mt-4 w-full" wire:loading.attr="disabled" wire:target="book" @disabled(! $date || ! $period)>
                        <span wire:loading.remove wire:target="book">{{ $this->depositAmount ? 'Accept and pay deposit' : 'Accept and book' }}</span>
                        <span wire:loading.flex wire:target="book" class="items-center gap-2"><x-lucide name="loader" class="size-4 animate-spin" /> Booking…</span>
                    </button>
                    <p class="mt-3 text-center text-xs text-muted-foreground">
                        @if ($this->depositAmount)
                            ₱{{ number_format($this->depositAmount, 2) }} deposit online now (GCash, Maya or card). The rest after the job.
                        @else
                            Pay after the job: cash, GCash or Maya.
                        @endif
                    </p>
                    <button type="button" wire:click="decline" wire:confirm="Decline this quote?" class="mt-3 inline-flex min-h-11 w-full cursor-pointer items-center justify-center text-sm font-semibold text-muted-foreground underline-offset-4 hover:underline">Decline quote</button>
                @endif
            </div>
        </div>
    </aside>
</div>
