<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\ReminderService;
use App\Support\Portal;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function show(ReminderService $reminders)
    {
        $customer = Portal::customer();
        $customer->load([
            'jobOrders' => fn ($q) => $q->with(['technician', 'quote', 'payments'])->latest('scheduled_date'),
            'quotes' => fn ($q) => $q->whereIn('status', ['sent', 'draft'])->whereDoesntHave('jobOrder')->latest(),
        ]);

        return view('portal.account', [
            'customer' => $customer,
            'upcoming' => $customer->jobOrders->whereIn('status', ['scheduled', 'in_progress'])->sortBy('scheduled_date'),
            'past' => $customer->jobOrders->whereIn('status', ['completed', 'cancelled'])->sortByDesc(fn ($job) => $job->completed_at ?? $job->cancelled_at ?? $job->scheduled_date),
            'openQuotes' => $customer->quotes->where('status', 'sent'),
            'reminder' => $customer->reminders()->whereIn('status', ['pending', 'sent'])->latest('due_on')->first(),
            'interval' => $reminders->intervalFor($customer),
        ]);
    }

    public function updateReminders(Request $request)
    {
        $data = $request->validate([
            'reminders' => ['required', 'in:on,off'],
            'interval' => ['nullable', 'integer', 'in:3,4,5,6'],
        ]);

        $customer = Portal::customer();
        $customer->update([
            'reminders_opt_out' => $data['reminders'] === 'off',
            'reminder_interval_months' => $data['interval'] ?? $customer->reminder_interval_months,
        ]);

        if ($data['reminders'] === 'on' && ($pending = $customer->reminders()->where('status', 'pending')->with('jobOrder')->first())) {
            $base = $pending->jobOrder?->completed_at ?? $pending->created_at;
            $pending->update(['due_on' => $base->copy()->addMonthsNoOverflow(app(ReminderService::class)->intervalFor($customer))]);
        }

        return back()->with('status', 'Reminder settings saved.');
    }

    /** Signed link from an SMS (e.g. cleaning reminder). */
    public function link(Request $request, Customer $customer)
    {
        Portal::login($customer);

        return $request->query('to') === 'rebook'
            ? redirect()->to(route('home', ['repeat' => 1]).'#estimate')
            : redirect()->route('portal.account');
    }

    public function logout()
    {
        Portal::logout();

        return redirect()->route('home');
    }
}
