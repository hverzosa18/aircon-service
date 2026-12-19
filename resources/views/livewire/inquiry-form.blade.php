@php($estimate = $this->estimate)
<div>
@if ($submittedReference)
    {{-- Success state --}}
    <div class="card mx-auto max-w-xl p-8 text-center" role="status">
        <span class="mx-auto grid size-14 place-items-center rounded-full bg-green-50 text-success"><x-lucide name="check-circle" class="size-8" /></span>
        <h3 class="mt-4 text-2xl font-bold">Inquiry received</h3>
        <p class="mt-2 text-muted-foreground">Reference <span class="font-mono font-semibold text-ink">{{ $submittedReference }}</span></p>
        @if ($submittedTotal)
            <p class="mt-6 text-sm text-muted-foreground">Your estimate</p>
            <p class="font-heading text-4xl font-bold text-foreground tabular-nums">₱{{ number_format($submittedTotal, 2) }}</p>
        @endif
        @if ($submittedHasDiagnostic)
            <p class="mt-3 text-sm text-muted-foreground">Repair items include the diagnostic fee only. Parts and labor are shown to you on site before any work starts.</p>
        @endif
        <p class="mt-6">We'll check it and text you a link to your final quote within business hours. From there you can pick your date and time.</p>
        <button type="button" wire:click="startOver" class="btn-ghost mt-6">Send another inquiry</button>
    </div>
@else
<form wire:submit="submit" class="grid gap-8 lg:grid-cols-[1fr_22rem]" novalidate>
    <div class="space-y-8">
        {{-- Step 1: units --}}
        <fieldset class="card p-5 sm:p-6">
            <legend class="sr-only">Your aircon units</legend>
            <div class="mb-5 flex items-center gap-3">
                <span class="grid size-8 place-items-center rounded-full bg-primary font-heading text-sm font-bold text-white" aria-hidden="true">1</span>
                <h3 class="text-xl font-semibold">Your units</h3>
            </div>

            <div class="space-y-4">
                @foreach ($items as $i => $item)
                    <div wire:key="item-{{ $i }}" class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-semibold text-muted-foreground">Unit {{ $i + 1 }}</p>
                            @if (count($items) > 1)
                                <button type="button" wire:click="removeItem({{ $i }})" class="inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-lg px-2 text-sm font-semibold text-destructive hover:bg-red-50" aria-label="Remove unit {{ $i + 1 }}">
                                    <x-lucide name="trash" class="size-4" /> Remove
                                </button>
                            @endif
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.4fr_1.2fr_0.8fr_0.7fr]">
                            <div>
                                <label for="svc-{{ $i }}" class="field-label">Service</label>
                                <select id="svc-{{ $i }}" wire:model.live="items.{{ $i }}.service_type_id" class="field" @error("items.$i.service_type_id") aria-invalid="true" @enderror>
                                    @foreach ($this->services as $service)
                                        <option value="{{ $service->id }}">{{ $service->name }}</option>
                                    @endforeach
                                </select>
                                @error("items.$i.service_type_id") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="unit-{{ $i }}" class="field-label">Unit type</label>
                                <select id="unit-{{ $i }}" wire:model.live="items.{{ $i }}.unit_type_id" class="field">
                                    @foreach ($this->unitTypes as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                    @endforeach
                                </select>
                                @error("items.$i.unit_type_id") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="hp-{{ $i }}" class="field-label">Horsepower</label>
                                <select id="hp-{{ $i }}" wire:model.live="items.{{ $i }}.horsepower" class="field">
                                    @forelse ($this->horsepowerOptions($i) as $hp)
                                        <option value="{{ $hp }}">{{ rtrim(rtrim(number_format($hp, 2), '0'), '.') }} HP</option>
                                    @empty
                                        <option value="">Not offered</option>
                                    @endforelse
                                </select>
                                @error("items.$i.horsepower") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="qty-{{ $i }}" class="field-label">How many</label>
                                <input id="qty-{{ $i }}" type="number" inputmode="numeric" min="1" max="50" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" class="field">
                                @error("items.$i.quantity") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div class="mt-4">
                            <label for="brand-{{ $i }}" class="field-label">Brand <span class="font-normal text-muted-foreground">(optional)</span></label>
                            <input id="brand-{{ $i }}" type="text" wire:model.blur="items.{{ $i }}.brand" class="field sm:max-w-xs" placeholder="e.g. Carrier, Koppel">
                        </div>
                    </div>
                @endforeach
            </div>

            @if (count($items) < 10)
                <button type="button" wire:click="addItem" class="btn-ghost mt-4">
                    <x-lucide name="plus" class="size-4" /> Add another unit
                </button>
            @endif

            <div class="mt-6">
                <label for="problem" class="field-label">What's the problem? <span class="font-normal text-muted-foreground">(optional)</span></label>
                <textarea id="problem" wire:model.blur="problem" rows="3" class="field" placeholder="e.g. Not cold, leaking water, loud noise, for cleaning only"></textarea>
                @error('problem') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="mt-6">
                <span class="field-label">Photos <span class="font-normal text-muted-foreground">(optional, up to 4)</span></span>
                <p class="mb-2 text-sm text-muted-foreground">A photo of the unit's sticker and the problem helps us quote faster.</p>
                <label for="photos" class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border-2 border-dashed border-border bg-white px-4 py-5 text-sm font-semibold text-foreground transition-colors duration-150 hover:bg-muted">
                    <x-lucide name="camera" /> Choose photos
                    <input id="photos" type="file" wire:model="photos" multiple accept="image/*" class="sr-only">
                </label>
                <p wire:loading wire:target="photos" class="mt-2 text-sm text-muted-foreground">Uploading…</p>
                @error('photos') <p class="field-error">{{ $message }}</p> @enderror
                @error('photos.*') <p class="field-error">{{ $message }}</p> @enderror
                @if ($photos)
                    <ul class="mt-3 flex flex-wrap gap-3">
                        @foreach ($photos as $p => $photo)
                            <li wire:key="photo-{{ $p }}" class="relative">
                                @if (method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                                    <img src="{{ $photo->temporaryUrl() }}" alt="Uploaded photo {{ $p + 1 }}" class="size-20 rounded-lg border border-border object-cover" width="80" height="80">
                                @else
                                    <span class="grid size-20 place-items-center rounded-lg border border-border bg-muted text-xs">Photo {{ $p + 1 }}</span>
                                @endif
                                <button type="button" wire:click="removePhoto({{ $p }})" class="absolute -top-2 -right-2 grid size-7 cursor-pointer place-items-center rounded-full bg-ink text-white" aria-label="Remove photo {{ $p + 1 }}">
                                    <x-lucide name="x" class="size-4" />
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </fieldset>

        {{-- Step 2: where and when --}}
        <fieldset class="card p-5 sm:p-6">
            <legend class="sr-only">Where and when</legend>
            <div class="mb-5 flex items-center gap-3">
                <span class="grid size-8 place-items-center rounded-full bg-primary font-heading text-sm font-bold text-white" aria-hidden="true">2</span>
                <h3 class="text-xl font-semibold">Where and when</h3>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="address" class="field-label">Service address</label>
                    <input id="address" type="text" autocomplete="street-address" wire:model.blur="address" class="field" placeholder="House no., street, barangay, city" @error('address') aria-invalid="true" aria-describedby="address-error" @enderror>
                    @error('address') <p id="address-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="zone" class="field-label">Area</label>
                    <select id="zone" wire:model.live="travel_zone_id" class="field" @error('travel_zone_id') aria-invalid="true" aria-describedby="zone-error" @enderror>
                        <option value="">Choose your area</option>
                        @foreach ($this->zones as $zone)
                            <option value="{{ $zone->id }}">{{ $zone->name }}{{ $zone->areas ? " ({$zone->areas})" : '' }} · {{ (float) $zone->fee > 0 ? '₱'.number_format($zone->fee).' travel fee' : 'no travel fee' }}</option>
                        @endforeach
                    </select>
                    @error('travel_zone_id') <p id="zone-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="date" class="field-label">Preferred date</label>
                    <input id="date" type="date" min="{{ today()->toDateString() }}" wire:model.blur="preferred_date" class="field">
                    @error('preferred_date') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="field-label" id="slot-label">Preferred time</span>
                    <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-labelledby="slot-label">
                        @foreach (\App\Models\Inquiry::SLOTS as $value => $label)
                            <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border px-2 text-center text-sm font-semibold transition-colors duration-150 has-checked:border-primary has-checked:bg-primary has-checked:text-white border-slate-300 bg-white hover:bg-muted">
                                <input type="radio" wire:model.live="preferred_slot" value="{{ $value }}" class="sr-only">
                                {{ \Illuminate\Support\Str::before($label, ' (') }}
                                <span class="sr-only">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </fieldset>

        {{-- Step 3: contact --}}
        <fieldset class="card p-5 sm:p-6">
            <legend class="sr-only">Your contact details</legend>
            <div class="mb-5 flex items-center gap-3">
                <span class="grid size-8 place-items-center rounded-full bg-primary font-heading text-sm font-bold text-white" aria-hidden="true">3</span>
                <h3 class="text-xl font-semibold">Your contact details</h3>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="name" class="field-label">Full name</label>
                    <input id="name" type="text" autocomplete="name" wire:model.blur="name" class="field" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name') <p id="name-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="field-label">Mobile number</label>
                    <input id="phone" type="tel" inputmode="tel" autocomplete="tel" wire:model.blur="phone" class="field" placeholder="0917 123 4567" aria-describedby="phone-help @error('phone') phone-error @enderror" @error('phone') aria-invalid="true" @enderror>
                    <p id="phone-help" class="mt-1.5 text-sm text-muted-foreground">We text your booking confirmation here.</p>
                    @error('phone') <p id="phone-error" class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="field-label">Email <span class="font-normal text-muted-foreground">(optional)</span></label>
                    <input id="email" type="email" autocomplete="email" wire:model.blur="email" class="field">
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="promo" class="field-label">Promo code <span class="font-normal text-muted-foreground">(optional)</span></label>
                    <input id="promo" type="text" autocapitalize="characters" wire:model.live.debounce.600ms="promo_code" class="field uppercase" aria-describedby="promo-status">
                    <p id="promo-status" class="mt-1.5 text-sm" aria-live="polite">
                        @if ($promo_code && $estimate->promoInvalid)
                            <span class="font-medium text-destructive">This code isn't valid right now.</span>
                        @elseif ($promo_code && collect($estimate->lines)->where('type', 'discount')->isNotEmpty())
                            <span class="font-medium text-success">Code applied.</span>
                        @endif
                    </p>
                </div>
            </div>
        </fieldset>
    </div>

    {{-- Live estimate --}}
    <aside class="lg:sticky lg:top-24 lg:self-start" aria-labelledby="summary-heading">
        <div class="card overflow-hidden">
            <div class="bg-primary px-5 py-4 text-white">
                <h3 id="summary-heading" class="font-heading text-lg font-semibold text-white">Your estimate</h3>
                <p class="text-sm text-blue-100">Updates as you choose</p>
            </div>
            <div class="p-5" aria-live="polite">
                @if ($estimate->isEmpty())
                    <p class="text-sm text-muted-foreground">Pick a service, unit type and horsepower to see your estimate.</p>
                @else
                    <ul class="space-y-3 text-sm">
                        @foreach ($estimate->lines as $line)
                            <li class="flex justify-between gap-3">
                                <span class="{{ $line['type'] === 'discount' ? 'text-success' : 'text-ink' }}">
                                    {{ $line['description'] }}
                                    @if ($line['quantity'] > 1 && $line['type'] !== 'discount')
                                        <span class="text-muted-foreground">× {{ (int) $line['quantity'] }}</span>
                                    @endif
                                </span>
                                <span class="shrink-0 font-semibold tabular-nums {{ $line['type'] === 'discount' ? 'text-success' : '' }}">
                                    {{ $line['amount'] < 0 ? '−' : '' }}₱{{ number_format(abs($line['amount']), 2) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4 flex items-baseline justify-between border-t border-border pt-4">
                        <span class="font-heading font-semibold text-foreground">Estimated total</span>
                        <span class="font-heading text-2xl font-bold text-foreground tabular-nums">₱{{ number_format($estimate->total(), 2) }}</span>
                    </div>
                    @if (! $travel_zone_id)
                        <p class="mt-2 text-xs text-muted-foreground">Travel fee is added once you choose your area.</p>
                    @endif
                @endif

                @if ($estimate->unpriced)
                    <p class="mt-4 flex gap-2 rounded-lg bg-muted p-3 text-sm text-muted-foreground">
                        <x-lucide name="info" class="mt-0.5 size-4 text-primary" />
                        <span>We'll quote {{ implode(', ', $estimate->unpriced) }} after checking.</span>
                    </p>
                @endif

                @if ($estimate->hasDiagnostic)
                    <p class="mt-4 flex gap-2 rounded-lg bg-orange-50 p-3 text-sm text-ink">
                        <x-lucide name="wrench" class="mt-0.5 size-4 text-accent" />
                        <span>Repairs start with a diagnostic fee. The technician shows you the parts and labor cost on site, and nothing is done without your OK.</span>
                    </p>
                @endif

                <button type="submit" class="btn-accent mt-5 w-full" wire:loading.attr="disabled" wire:target="submit,photos">
                    <span wire:loading.remove wire:target="submit">Send inquiry</span>
                    <span wire:loading.flex wire:target="submit" class="items-center gap-2"><x-lucide name="loader" class="size-4 animate-spin" /> Sending…</span>
                </button>
                @if ($errors->any())
                    <p class="mt-3 text-sm font-medium text-destructive" role="alert">Please check the highlighted fields.</p>
                @endif
                <p class="mt-3 text-center text-xs text-muted-foreground">No payment needed now. Final price is confirmed by SMS.</p>
            </div>
        </div>
    </aside>
</form>
@endif
</div>
