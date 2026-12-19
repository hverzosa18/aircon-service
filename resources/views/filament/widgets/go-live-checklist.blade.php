{{-- Inline styles: Filament's stylesheet doesn't include utilities used only in app views. --}}
<x-filament-widgets::widget>
    <x-filament::section
        icon="heroicon-o-clipboard-document-check"
        icon-color="warning"
        :heading="'Before going live: '.count($problems).' '.str('item')->plural(count($problems)).' to sort out'"
        description="So customers get real SMS, payments and backups. Run php artisan app:check on the server for the full list."
        collapsible
        :collapsed="! app()->isProduction()"
    >
        <ul style="margin: 0; padding: 0; list-style: none;">
            @foreach ($problems as $problem)
                <li style="display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.625rem 0; {{ $loop->first ? '' : 'border-top: 1px solid color-mix(in oklab, var(--gray-500) 25%, transparent);' }}">
                    <span style="flex-shrink: 0; width: 3.25rem;">
                        <x-filament::badge :color="$problem['status'] === 'fail' ? 'danger' : 'warning'">
                            {{ $problem['status'] === 'fail' ? 'Fix' : 'Check' }}
                        </x-filament::badge>
                    </span>
                    <span style="font-size: 0.875rem; line-height: 1.4;">
                        <span style="display: block; font-weight: 600;">{{ $problem['check'] }}</span>
                        <span style="display: block; color: var(--gray-500);">{{ $problem['detail'] }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
