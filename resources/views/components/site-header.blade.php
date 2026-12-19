<header class="border-b border-border bg-white">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2 font-heading text-lg font-bold leading-tight text-foreground">
            <span class="grid size-9 place-items-center rounded-lg bg-primary text-white"><x-lucide name="snowflake" /></span>
            {{ config('business.name') }}
        </a>
        <a href="tel:{{ preg_replace('/\D/', '', config('business.phone')) }}" class="btn-ghost whitespace-nowrap px-4">
            <x-lucide name="phone" class="size-4" /> <span class="hidden sm:inline">{{ config('business.phone') }}</span><span class="sm:hidden">Call us</span>
        </a>
    </div>
</header>
