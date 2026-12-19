<x-layouts.site :title="'Quote '.$quote->number.' · '.config('business.name')">
    <x-site-header />
    <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        <livewire:quote-booking :quote="$quote" />
    </main>
</x-layouts.site>
