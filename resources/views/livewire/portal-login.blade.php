<div class="card p-6 sm:p-8">
    <h1 class="text-2xl font-bold">Your bookings</h1>
    <p class="mt-1 text-muted-foreground">See upcoming jobs, receipts and cleaning reminders. No password needed.</p>

    @if (! $codeSent)
        <form wire:submit="sendCode" class="mt-6 space-y-4">
            <div>
                <label for="portal-phone" class="field-label">Mobile number you booked with</label>
                <input id="portal-phone" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" class="field" placeholder="0917 123 4567" @error('phone') aria-invalid="true" aria-describedby="portal-phone-error" @enderror>
                @error('phone') <p id="portal-phone-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <button class="btn-primary w-full" wire:loading.attr="disabled" wire:target="sendCode">Text me a code</button>
        </form>
    @else
        <form wire:submit="verify" class="mt-6 space-y-4">
            <p class="rounded-lg bg-muted p-3 text-sm" role="status">If <span class="font-semibold">{{ $phone }}</span> has bookings with us, we texted it a 6-digit code.</p>
            <div>
                <label for="portal-code" class="field-label">Code</label>
                <input id="portal-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" class="field text-center font-mono text-2xl tracking-[0.4em]" @error('code') aria-invalid="true" aria-describedby="portal-code-error" @enderror>
                @error('code') <p id="portal-code-error" class="field-error">{{ $message }}</p> @enderror
            </div>
            <button class="btn-primary w-full" wire:loading.attr="disabled" wire:target="verify">Sign in</button>
            <button type="button" wire:click="startOver" class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center text-sm font-semibold text-primary">Use a different number</button>
        </form>
    @endif
</div>
