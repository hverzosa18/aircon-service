<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reminders:send', function (App\Services\ReminderService $reminders) {
    $this->info($reminders->sendDue().' cleaning reminder(s) sent.');
})->purpose('Text customers whose aircon cleaning is due');

Illuminate\Support\Facades\Schedule::command('reminders:send')->dailyAt('09:00')->timezone('Asia/Manila');
