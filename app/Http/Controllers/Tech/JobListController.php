<?php

namespace App\Http\Controllers\Tech;

use App\Http\Controllers\Controller;
use App\Models\JobOrder;
use Illuminate\Http\Request;

class JobListController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        $jobs = JobOrder::with('customer')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('technician_id', $user->technician->id))
            ->where(fn ($q) => $q->whereIn('status', ['scheduled', 'in_progress'])
                ->orWhere(fn ($q) => $q->where('status', 'completed')->whereDate('completed_at', today())))
            ->whereDate('scheduled_date', '<=', today()->addDays(7))
            ->orderBy('scheduled_date')->orderByDesc('slot')
            ->get()
            ->groupBy(fn (JobOrder $job) => $job->scheduled_date->isToday() ? 'Today' : ($job->scheduled_date->isPast() ? 'Overdue' : $job->scheduled_date->format('l, M j')));

        return view('tech.jobs', compact('jobs', 'user'));
    }
}
