<x-layouts.tech title="My jobs">
    <p class="text-sm text-muted-foreground">Signed in as <span class="font-semibold text-ink">{{ $user->technician?->name ?? $user->name }}</span>{{ $user->isAdmin() ? ' (admin: all technicians)' : '' }}</p>

    @forelse ($jobs as $group => $groupJobs)
        <h2 class="mt-6 mb-3 text-lg font-semibold {{ $group === 'Overdue' ? 'text-destructive' : '' }}">{{ $group }}</h2>
        <ul class="space-y-3">
            @foreach ($groupJobs as $job)
                <li>
                    <a href="{{ route('tech.job', $job) }}" class="card flex items-center gap-4 p-4 transition-colors duration-150 hover:bg-muted">
                        <div class="min-w-0 flex-1">
                            <p class="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                                {{ ucfirst($job->slot) }} · <span class="font-mono">{{ $job->number }}</span>
                            </p>
                            <p class="truncate font-heading text-lg font-semibold text-foreground">{{ $job->customer->name }}</p>
                            <p class="truncate text-sm text-muted-foreground">{{ $job->address }}</p>
                        </div>
                        <x-job-status :status="$job->status" />
                        <x-lucide name="chevron-right" class="size-5 text-muted-foreground" />
                    </a>
                </li>
            @endforeach
        </ul>
    @empty
        <div class="card mt-6 p-8 text-center">
            <p class="font-heading text-lg font-semibold text-foreground">No jobs this week</p>
            <p class="mt-1 text-sm text-muted-foreground">New jobs appear here when the office assigns them to you.</p>
        </div>
    @endforelse
</x-layouts.tech>
