@props(['status'])
@php($styles = [
    'scheduled' => 'bg-blue-50 text-primary',
    'in_progress' => 'bg-orange-50 text-accent',
    'completed' => 'bg-green-50 text-success',
    'cancelled' => 'bg-red-50 text-destructive',
])
<span {{ $attributes->merge(['class' => 'shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold '.($styles[$status] ?? 'bg-muted')]) }}>{{ \App\Models\JobOrder::STATUSES[$status] ?? $status }}</span>
