<header class="border-b border-border bg-white">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 py-3 sm:gap-4 sm:px-6">
        <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2 font-heading text-lg font-bold leading-tight whitespace-nowrap text-foreground">
            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary text-white"><x-lucide name="snowflake" /></span>
            {{ config('business.name') }}
        </a>
        <div class="flex shrink-0 items-center gap-1">
            <a href="{{ route('portal.account') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold whitespace-nowrap text-foreground hover:bg-muted">My bookings</a>
            <a href="tel:{{ preg_replace('/\D/', '', config('business.phone')) }}" class="btn-ghost min-w-11 whitespace-nowrap px-3 sm:px-4" aria-label="Call us at {{ config('business.phone') }}">
                <x-lucide name="phone" class="size-4" /> <span class="hidden sm:inline">{{ config('business.phone') }}</span>
            </a>
        </div>
    </div>
</header>
