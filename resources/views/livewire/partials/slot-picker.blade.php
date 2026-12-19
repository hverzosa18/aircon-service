<div class="mt-5 grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Available slots">
    @forelse ($days as $day)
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

