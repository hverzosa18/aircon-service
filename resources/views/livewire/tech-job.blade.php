@php($open = in_array($job->status, ['scheduled', 'in_progress'], true))
@php($pending = $job->extras->where('approved', false))
@php($approved = $job->extras->where('approved', true))
@php($pendingTotal = $pending->sum('amount'))
<div class="space-y-5">
    {{-- Customer --}}
    <section class="card p-5" aria-labelledby="customer-heading">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-muted-foreground">{{ $job->scheduled_date->format('D, M j') }} · {{ \App\Models\Inquiry::SLOTS[$job->slot] ?? $job->slot }}</p>
                <h1 id="customer-heading" class="mt-1 text-2xl font-bold">{{ $job->customer->name }}</h1>
                <p class="mt-1 text-muted-foreground">{{ $job->address }}</p>
            </div>
            <x-job-status :status="$job->status" />
        </div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a href="tel:{{ $job->customer->phone }}" class="btn-ghost"><x-lucide name="phone" class="size-4" /> Call</a>
            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($job->address ?? '') }}" target="_blank" rel="noopener" class="btn-ghost"><x-lucide name="map-pin" class="size-4" /> Map</a>
        </div>
        @if ($job->quote?->lines?->isNotEmpty())
            <details class="mt-4 rounded-lg bg-muted p-3 text-sm">
                <summary class="flex min-h-11 cursor-pointer items-center font-semibold">Quoted work · ₱{{ number_format($job->quoted_total, 2) }}</summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($job->quote->lines as $line)
                        <li class="flex justify-between gap-3"><span>{{ $line->description }}{{ (float) $line->quantity != 1 ? ' × '.rtrim(rtrim((string) $line->quantity, '0'), '.') : '' }}</span><span class="tabular-nums">{{ $line->amount < 0 ? '−' : '' }}₱{{ number_format(abs($line->amount), 2) }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if ($job->notes)
            <p class="mt-3 text-sm"><span class="font-semibold">Office notes:</span> {{ $job->notes }}</p>
        @endif
        @if ($job->status === 'scheduled')
            <button type="button" wire:click="start" class="btn-primary mt-4 w-full"><x-lucide name="play" class="size-4" /> Start job</button>
        @endif
    </section>

    {{-- Checklist --}}
    <section class="card p-5" aria-labelledby="checklist-heading">
        @php($doneCount = collect($job->checklist)->where('done', true)->count())
        <div class="flex items-baseline justify-between">
            <h2 id="checklist-heading" class="text-lg font-semibold">Checklist</h2>
            <p class="text-sm text-muted-foreground">{{ $doneCount }} of {{ count($job->checklist ?? []) }} done</p>
        </div>
        <ul class="mt-3 divide-y divide-slate-100">
            @foreach ($job->checklist ?? [] as $i => $task)
                <li wire:key="task-{{ $i }}">
                    <label class="flex min-h-12 cursor-pointer items-center gap-3 py-1">
                        <input type="checkbox" class="size-6 shrink-0 rounded border-slate-300 accent-primary" wire:click="toggleTask({{ $i }})" @checked($task['done'] ?? false) @disabled(! $open)>
                        <span class="{{ ($task['done'] ?? false) ? 'text-muted-foreground line-through' : '' }}">{{ $task['task'] }}</span>
                    </label>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Photos --}}
    <section class="card p-5" aria-labelledby="photos-heading">
        <h2 id="photos-heading" class="text-lg font-semibold">Photos</h2>
        @if ($job->photos)
            <ul class="mt-3 grid grid-cols-3 gap-2">
                @foreach ($job->photos as $p => $path)
                    <li wire:key="photo-{{ $p }}"><a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" target="_blank" rel="noopener"><img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" alt="Job photo {{ $p + 1 }}" class="aspect-square w-full rounded-lg border border-border object-cover" loading="lazy" width="160" height="160"></a></li>
                @endforeach
            </ul>
        @endif
        @if ($open)
            <label for="job-photos" class="mt-3 flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border bg-white px-4 text-sm font-semibold text-foreground hover:bg-muted">
                <x-lucide name="camera" /> Add before / after photos
                <input id="job-photos" type="file" accept="image/*" capture="environment" multiple wire:model="newPhotos" class="sr-only">
            </label>
            <p wire:loading wire:target="newPhotos" class="mt-2 text-sm text-muted-foreground">Uploading…</p>
            @error('newPhotos') <p class="field-error">{{ $message }}</p> @enderror
            @error('newPhotos.*') <p class="field-error">{{ $message }}</p> @enderror
        @endif
    </section>

    {{-- On-site charges --}}
    <section class="card p-5" aria-labelledby="extras-heading">
        <h2 id="extras-heading" class="text-lg font-semibold">On-site charges</h2>
        <p class="mt-1 text-sm text-muted-foreground">Parts and labor found on site. Get the customer's signature before doing the work.</p>

        @if ($approved->isNotEmpty())
            <h3 class="mt-4 text-sm font-semibold text-success">Approved{{ $job->signed_by && $job->extras_approved_at ? ' by '.$job->signed_by : '' }}</h3>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($approved as $extra)
                    <li class="flex justify-between gap-3"><span>{{ $extra->description }} × {{ rtrim(rtrim((string) $extra->quantity, '0'), '.') }}</span><span class="font-semibold tabular-nums">₱{{ number_format($extra->amount, 2) }}</span></li>
                @endforeach
            </ul>
        @endif

        @if ($pending->isNotEmpty())
            <h3 class="mt-4 text-sm font-semibold text-accent">Waiting for customer approval</h3>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($pending as $extra)
                    <li wire:key="extra-{{ $extra->id }}" class="flex items-center justify-between gap-3">
                        <span>{{ $extra->description }} × {{ rtrim(rtrim((string) $extra->quantity, '0'), '.') }}</span>
                        <span class="flex items-center gap-1">
                            <span class="font-semibold tabular-nums">₱{{ number_format($extra->amount, 2) }}</span>
                            @if ($open)
                                <button type="button" wire:click="removeExtra({{ $extra->id }})" class="grid size-11 cursor-pointer place-items-center rounded-lg text-destructive hover:bg-red-50" aria-label="Remove {{ $extra->description }}"><x-lucide name="trash" class="size-4" /></button>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($open)
            <form wire:submit="addExtra" class="mt-5 space-y-3 rounded-xl bg-slate-50 p-4">
                <div>
                    <label for="add-on" class="field-label">From price list <span class="font-normal text-muted-foreground">(optional)</span></label>
                    <select id="add-on" wire:model.live="addOnId" class="field">
                        <option value="">Custom part or labor</option>
                        @foreach ($this->addOns as $addOn)
                            <option value="{{ $addOn->id }}">{{ $addOn->name }} · ₱{{ number_format($addOn->unit_price) }} {{ $addOn->unit_label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="extra-desc" class="field-label">Description</label>
                    <input id="extra-desc" type="text" wire:model="extraDescription" class="field" placeholder="e.g. Run capacitor 35uF" @error('extraDescription') aria-invalid="true" @enderror>
                    @error('extraDescription') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="extra-qty" class="field-label">Qty</label>
                        <input id="extra-qty" type="number" inputmode="decimal" step="0.5" min="0" wire:model="extraQuantity" class="field">
                        @error('extraQuantity') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="extra-price" class="field-label">Unit price (₱)</label>
                        <input id="extra-price" type="number" inputmode="decimal" min="0" wire:model="extraUnitPrice" class="field">
                        @error('extraUnitPrice') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <button class="btn-ghost w-full"><x-lucide name="plus" class="size-4" /> Add charge</button>
            </form>

            @if ($pending->isNotEmpty())
                <form wire:submit="approveExtras" class="mt-5 rounded-xl border-2 border-accent/40 bg-orange-50/50 p-4">
                    <h3 class="font-heading font-semibold text-foreground">Customer approval</h3>
                    <p class="mt-1 text-sm">Hand the phone to the customer. Extra charges: <span class="font-semibold tabular-nums">₱{{ number_format($pendingTotal, 2) }}</span>. New total: <span class="font-semibold tabular-nums">₱{{ number_format($job->amountDue() + $pendingTotal, 2) }}</span>.</p>
                    <div class="mt-3">
                        <label for="approver" class="field-label">Customer name</label>
                        <input id="approver" type="text" wire:model="approverName" class="field">
                        @error('approverName') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="mt-3">
                        <x-signature-pad model="approvalSignature" id="approval-signature" label="Customer signature: I approve these charges" />
                        @error('approvalSignature') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <button class="btn-accent mt-4 w-full" wire:loading.attr="disabled" wire:target="approveExtras">Approve charges</button>
                </form>
            @endif
        @endif
    </section>

    {{-- Payment --}}
    <section class="card p-5" aria-labelledby="payment-heading">
        <h2 id="payment-heading" class="text-lg font-semibold">Payment</h2>
        <dl class="mt-3 space-y-1 text-sm">
            <div class="flex justify-between"><dt class="text-muted-foreground">Quoted</dt><dd class="tabular-nums">₱{{ number_format($job->quoted_total, 2) }}</dd></div>
            <div class="flex justify-between"><dt class="text-muted-foreground">Approved extras</dt><dd class="tabular-nums">₱{{ number_format($job->extra_total, 2) }}</dd></div>
            @if ($job->depositPaid() > 0)
                <div class="flex justify-between"><dt class="text-muted-foreground">Deposit paid online</dt><dd class="tabular-nums text-success">−₱{{ number_format($job->depositPaid(), 2) }}</dd></div>
            @endif
            <div class="flex justify-between border-t border-border pt-2 text-base"><dt class="font-heading font-semibold text-foreground">{{ $job->depositPaid() > 0 ? 'Collect on site' : 'Total due' }}</dt><dd class="font-heading text-xl font-bold text-foreground tabular-nums">₱{{ number_format($job->balanceDue(), 2) }}</dd></div>
        </dl>

        @if ($job->status === 'completed')
            <div class="mt-4 rounded-lg bg-green-50 p-4" role="status">
                <p class="font-semibold text-success">Paid ₱{{ number_format($job->amount_paid, 2) }} via {{ \App\Models\JobOrder::PAYMENT_METHODS[$job->payment_method] ?? $job->payment_method }}</p>
                <p class="mt-1 text-sm">Receipt {{ $job->receipt_number }} was sent to the customer by SMS.</p>
                <a href="{{ $job->receiptUrl() }}" target="_blank" rel="noopener" class="btn-ghost mt-3 w-full"><x-lucide name="printer" class="size-4" /> Open receipt</a>
            </div>
        @elseif ($open)
            @if ($pending->isNotEmpty())
                <p class="mt-4 rounded-lg bg-orange-50 p-3 text-sm">Charges waiting for approval are not included. Unapproved charges are dropped when you complete the job.</p>
            @endif
            <form wire:submit="complete" class="mt-4 space-y-4">
                <fieldset>
                    <legend class="field-label">Paid with</legend>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (\App\Models\JobOrder::PAYMENT_METHODS as $value => $label)
                            <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-sm font-semibold transition-colors duration-150 hover:bg-muted has-checked:border-primary has-checked:bg-primary has-checked:text-white">
                                <input type="radio" wire:model="paymentMethod" value="{{ $value }}" class="sr-only"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('paymentMethod') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <div>
                    <label for="amount-paid" class="field-label">Amount received (₱)</label>
                    <input id="amount-paid" type="number" inputmode="decimal" min="0" step="0.01" wire:model="amountPaid" class="field">
                    @error('amountPaid') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="signer" class="field-label">Customer name</label>
                    <input id="signer" type="text" wire:model="signerName" class="field">
                    @error('signerName') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <x-signature-pad model="completionSignature" id="completion-signature" label="Customer signature: job done and paid" />
                    @error('completionSignature') <p class="field-error" role="alert">{{ $message }}</p> @enderror
                </div>
                <button class="btn-accent w-full" wire:loading.attr="disabled" wire:target="complete">
                    <span wire:loading.remove wire:target="complete">Complete job and send receipt</span>
                    <span wire:loading.flex wire:target="complete" class="items-center gap-2"><x-lucide name="loader" class="size-4 animate-spin" /> Saving…</span>
                </button>
            </form>
        @endif
    </section>
</div>
