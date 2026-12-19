<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Slots customers can book themselves. Each half-day slot holds as many jobs
 * as there are active technicians (or BUSINESS_JOBS_PER_SLOT if set).
 */
class BookingSlots
{
    public function capacity(): int
    {
        return (int) (config('business.jobs_per_slot') ?: max(1, Technician::where('is_active', true)->count()));
    }

    /** @return Collection<int, array{date:string, label:string, slots:array<string, int>}> */
    public function upcoming(int $days = 14): Collection
    {
        $start = today()->addDays((int) config('business.booking_lead_days', 1));
        $end = $start->copy()->addDays($days - 1);
        $capacity = $this->capacity();

        $booked = JobOrder::whereBetween('scheduled_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->get(['scheduled_date', 'slot'])
            ->countBy(fn (JobOrder $job) => $job->scheduled_date->toDateString().'|'.$job->slot);

        return collect(range(0, $days - 1))
            ->map(fn ($i) => $start->copy()->addDays($i))
            ->reject(fn (Carbon $day) => in_array($day->dayOfWeek, config('business.closed_days', [0]), true))
            ->map(fn (Carbon $day) => [
                'date' => $day->toDateString(),
                'label' => $day->format('D, M j'),
                'slots' => collect(Inquiry::SLOTS)->keys()->mapWithKeys(fn ($slot) => [
                    $slot => max(0, $capacity - ($booked[$day->toDateString().'|'.$slot] ?? 0)),
                ])->all(),
            ])
            ->values();
    }

    public function isAvailable(string $date, string $slot): bool
    {
        $day = $this->upcoming(60)->firstWhere('date', $date);

        return $day !== null && ($day['slots'][$slot] ?? 0) > 0;
    }
}
