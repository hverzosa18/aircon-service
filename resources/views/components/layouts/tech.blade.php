@props(['title' => null, 'back' => null])
<x-layouts.site :title="($title ? $title.' · ' : '').'Technician · '.config('business.name')">
    <header class="sticky top-0 z-30 bg-primary text-white">
        <div class="mx-auto flex max-w-2xl items-center gap-3 px-4 py-3">
            @if ($back)
                <a href="{{ $back }}" class="-ml-2 grid size-11 place-items-center rounded-lg hover:bg-white/10" aria-label="Back to my jobs">
                    <x-lucide name="chevron-left" class="size-6" />
                </a>
            @endif
            <p class="min-w-0 flex-1 truncate font-heading text-lg font-semibold">{{ $title ?? config('business.name') }}</p>
            @auth
                <form method="POST" action="{{ route('tech.logout') }}">
                    @csrf
                    <button class="inline-flex min-h-11 cursor-pointer items-center rounded-lg px-3 text-sm font-semibold hover:bg-white/10">Sign out</button>
                </form>
            @endauth
        </div>
    </header>
    <main class="mx-auto max-w-2xl px-4 py-5 pb-16">
        {{ $slot }}
    </main>
</x-layouts.site>
