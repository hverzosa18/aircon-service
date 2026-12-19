<x-layouts.site>
    {{-- Header --}}
    <header class="sticky top-0 z-30 border-b border-border bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2 font-heading text-lg font-bold leading-tight text-foreground">
                <span class="grid size-9 place-items-center rounded-lg bg-primary text-white"><x-lucide name="snowflake" /></span>
                {{ config('business.name') }}
            </a>
            <nav class="flex items-center gap-2" aria-label="Contact">
                <a href="{{ route('portal.account') }}" class="hidden min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-foreground hover:bg-muted sm:inline-flex">My bookings</a>
                <a href="tel:{{ preg_replace('/\D/', '', config('business.phone')) }}" class="btn-ghost hidden sm:inline-flex">
                    <x-lucide name="phone" class="size-4" /> {{ config('business.phone') }}
                </a>
                <a href="#estimate" class="btn-accent whitespace-nowrap px-4">Get estimate</a>
            </nav>
        </div>
    </header>

    <main>
        {{-- Hero --}}
        <section class="border-b border-border bg-white">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[1.2fr_1fr] lg:py-20">
                <div>
                    <p class="mb-3 inline-flex items-center gap-2 rounded-full bg-muted px-3 py-1 text-sm font-semibold text-foreground">
                        <x-lucide name="clock" class="size-4" /> {{ config('business.hours') }} · {{ config('business.service_area') }}
                    </p>
                    <h1 class="max-w-[18ch] text-4xl font-bold leading-tight sm:text-5xl">Aircon cleaning, installation and repair, priced upfront.</h1>
                    <p class="mt-4 max-w-xl text-lg text-muted-foreground">
                        Tell us your units and get an instant estimate. We confirm your slot by SMS, and nothing is added to your bill without your OK.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="#estimate" class="btn-accent">Get my instant estimate</a>
                        <a href="{{ config('business.messenger_url') }}" class="btn-ghost" rel="noopener" target="_blank">
                            <x-lucide name="message" class="size-4" /> Message us
                        </a>
                    </div>
                </div>
                <ul class="grid content-center gap-3" aria-label="Why customers book with us">
                    @foreach ([
                        ['tag', 'Prices from a published table', 'Your estimate uses the same price list our technicians use.'],
                        ['shield', 'Repairs approved before work starts', 'We charge a diagnostic fee first. Parts and labor are shown to you on site for approval.'],
                        ['wallet', 'Pay cash, GCash or Maya', 'Pay after the job, with a receipt.'],
                    ] as [$icon, $title, $text])
                        <li class="card flex gap-4 p-5">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-muted text-primary"><x-lucide :name="$icon" /></span>
                            <div>
                                <p class="font-heading font-semibold text-foreground">{{ $title }}</p>
                                <p class="text-sm text-muted-foreground">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- Services and starting prices --}}
        <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6" aria-labelledby="services-heading">
            <h2 id="services-heading" class="text-2xl font-bold sm:text-3xl">Services and starting prices</h2>
            <p class="mt-2 text-muted-foreground">Prices depend on the unit type and horsepower. Your exact estimate is below.</p>
            <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($services as $service)
                    <li class="card flex flex-col p-5">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-lg font-semibold">{{ $service->name }}</h3>
                            @if ($service->is_diagnostic)
                                <span class="rounded-full bg-orange-50 px-2.5 py-0.5 text-xs font-semibold text-accent">Two-stage quote</span>
                            @endif
                        </div>
                        <p class="mt-1 flex-1 text-sm text-muted-foreground">{{ $service->description }}</p>
                        @if ($service->base_prices_min_amount)
                            <p class="mt-4 text-sm text-muted-foreground">
                                {{ $service->is_diagnostic ? 'Diagnostic from' : 'From' }}
                                <span class="font-heading text-xl font-bold text-foreground tabular-nums">₱{{ number_format($service->base_prices_min_amount) }}</span>
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Estimate form --}}
        <section id="estimate" class="scroll-mt-20 border-y border-border bg-white" aria-labelledby="estimate-heading">
            <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6">
                <h2 id="estimate-heading" class="text-2xl font-bold sm:text-3xl">Get an instant estimate</h2>
                <p class="mt-2 text-muted-foreground">Takes about 2 minutes. We reply by SMS to confirm your booking.</p>
                <div class="mt-8">
                    <livewire:inquiry-form />
                </div>
            </div>
        </section>

        {{-- How it works --}}
        <section class="mx-auto max-w-6xl px-4 py-14 sm:px-6" aria-labelledby="how-heading">
            <h2 id="how-heading" class="text-2xl font-bold sm:text-3xl">How it works</h2>
            <ol class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Send your units', 'Unit type, horsepower and the problem. Photos help.'],
                    ['Get your quote', 'We check the estimate and send the final quote by SMS.'],
                    ['We book a slot', 'Pick morning or afternoon. A technician is assigned.'],
                    ['Job done, then pay', 'Cash, GCash or Maya, with a receipt.'],
                ] as $i => [$title, $text])
                    <li class="card p-5">
                        <span class="grid size-9 place-items-center rounded-full bg-primary font-heading font-bold text-white">{{ $i + 1 }}</span>
                        <p class="mt-3 font-heading font-semibold text-foreground">{{ $title }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    </main>

    <footer class="border-t border-border bg-white">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p>&copy; {{ date('Y') }} {{ config('business.name') }} · {{ config('business.service_area') }}</p>
            <p class="flex flex-wrap gap-4">
                <a class="inline-flex min-h-11 items-center font-semibold text-foreground underline-offset-4 hover:underline" href="tel:{{ preg_replace('/\D/', '', config('business.phone')) }}">{{ config('business.phone') }}</a>
                <a class="inline-flex min-h-11 items-center font-semibold text-foreground underline-offset-4 hover:underline" href="{{ config('business.messenger_url') }}" rel="noopener" target="_blank">Messenger</a>
            </p>
        </div>
    </footer>
</x-layouts.site>
