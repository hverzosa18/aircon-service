<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Payment;
use App\Models\QuoteLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Business numbers for a date range. Money is counted on the day it was received. */
class ReportData
{
    public readonly Carbon $from;

    public readonly Carbon $to;

    public function __construct(Carbon|string|null $from = null, Carbon|string|null $to = null)
    {
        $this->from = Carbon::parse($from ?? now()->startOfMonth())->startOfDay();
        $this->to = Carbon::parse($to ?? now())->endOfDay();
    }

    public static function fromFilters(?array $filters): self
    {
        return new self($filters['from'] ?? null, $filters['to'] ?? null);
    }

    private function completedJobs()
    {
        return JobOrder::where('status', 'completed')->whereBetween('completed_at', [$this->from, $this->to]);
    }

    public function collectedOnSite(): float
    {
        return (float) JobOrder::whereNotNull('paid_at')->whereBetween('paid_at', [$this->from, $this->to])->sum('amount_paid');
    }

    /** Online payments received in the range, including ones refunded later (refunds are subtracted when they happen). */
    public function receivedOnline(): float
    {
        return (float) Payment::whereIn('status', ['paid', 'refunded'])->whereBetween('paid_at', [$this->from, $this->to])->sum('amount');
    }

    public function refunded(): float
    {
        return (float) Payment::where('status', 'refunded')->whereBetween('refunded_at', [$this->from, $this->to])->sum('amount');
    }

    public function collectedOnline(): float
    {
        return $this->receivedOnline() - $this->refunded();
    }

    public function collected(): float
    {
        return $this->collectedOnSite() + $this->collectedOnline();
    }

    public function jobsCompleted(): int
    {
        return $this->completedJobs()->count();
    }

    public function averageJobValue(): float
    {
        $jobs = $this->completedJobs()->get(['quoted_total', 'extra_total']);

        return $jobs->isEmpty() ? 0.0 : round($jobs->avg(fn ($j) => (float) $j->quoted_total + (float) $j->extra_total), 2);
    }

    /** @return array{inquiries:int, booked:int, rate:float} */
    public function conversion(): array
    {
        $inquiries = Inquiry::whereBetween('created_at', [$this->from, $this->to]);
        $total = (clone $inquiries)->count();
        $booked = (clone $inquiries)->whereIn('status', ['booked', 'closed'])->count();

        return ['inquiries' => $total, 'booked' => $booked, 'rate' => $total ? round($booked / $total * 100, 1) : 0.0];
    }

    /** Money received per week (Monday start), including weeks with nothing. */
    public function weekly(): Collection
    {
        $onSite = JobOrder::whereNotNull('paid_at')->whereBetween('paid_at', [$this->from, $this->to])->get(['paid_at', 'amount_paid'])
            ->map(fn ($j) => [$j->paid_at, (float) $j->amount_paid]);
        $online = Payment::whereIn('status', ['paid', 'refunded'])->whereBetween('paid_at', [$this->from, $this->to])->get(['paid_at', 'amount'])
            ->map(fn ($p) => [$p->paid_at, (float) $p->amount]);
        $refunds = Payment::where('status', 'refunded')->whereBetween('refunded_at', [$this->from, $this->to])->get(['refunded_at', 'amount'])
            ->map(fn ($p) => [$p->refunded_at, -(float) $p->amount]);

        $byWeek = $onSite->concat($online)->concat($refunds)
            ->groupBy(fn ($row) => $row[0]->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(fn ($rows) => round($rows->sum(fn ($r) => $r[1]), 2));

        $weeks = collect();
        for ($week = $this->from->copy()->startOfWeek(Carbon::MONDAY); $week->lte($this->to); $week->addWeek()) {
            $weeks->push(['week' => $week->toDateString(), 'label' => $week->format('M j'), 'amount' => $byWeek[$week->toDateString()] ?? 0.0]);
        }

        return $weeks;
    }

    /** Units and quoted revenue per service on jobs completed in the range. */
    public function services(): Collection
    {
        $jobQuoteIds = $this->completedJobs()->whereNotNull('quote_id')->pluck('quote_id');

        return QuoteLine::with('serviceType')
            ->whereIn('quote_id', $jobQuoteIds)
            ->where('type', 'service')
            ->get()
            ->groupBy(fn ($line) => $line->serviceType?->name ?? 'Other services')
            ->map(fn ($lines, $name) => [
                'key' => $name,
                'service' => $name,
                'units' => (int) $lines->sum('quantity'),
                'revenue' => round($lines->sum('amount'), 2),
            ])
            ->sortByDesc('revenue')
            ->values();
    }

    public function technicians(): Collection
    {
        return $this->completedJobs()->with('technician')->get()
            ->groupBy(fn ($job) => $job->technician?->name ?? 'Unassigned')
            ->map(fn ($jobs, $name) => [
                'key' => $name,
                'technician' => $name,
                'jobs' => $jobs->count(),
                'revenue' => round($jobs->sum(fn ($j) => $j->amountDue()), 2),
                'extras' => round($jobs->sum(fn ($j) => (float) $j->extra_total), 2),
            ])
            ->sortByDesc('revenue')
            ->values();
    }
}
