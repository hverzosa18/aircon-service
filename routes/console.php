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

Artisan::command('app:create-admin {--email=} {--name=}', function () {
    $email = $this->option('email') ?: $this->ask('Email');
    $name = $this->option('name') ?: $this->ask('Name', 'Admin');
    $password = $this->secret('Password (at least 12 characters)');

    $validator = Illuminate\Support\Facades\Validator::make(
        ['email' => $email, 'name' => $name, 'password' => $password],
        ['email' => ['required', 'email'], 'name' => ['required', 'max:100'], 'password' => ['required', 'string', 'min:12']],
    );
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    if ($this->secret('Type the password again') !== $password) {
        $this->error('The passwords do not match.');

        return 1;
    }

    $user = App\Models\User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password, 'role' => 'admin']);
    $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated')." admin {$email}. Sign in at ".url('/admin'));

    return 0;
})->purpose('Create or reset an admin login');

Artisan::command('app:check', function (App\Services\ReadinessCheck $check) {
    $results = $check->run();
    $label = ['ok' => '<fg=green>OK</>', 'warn' => '<fg=yellow>CHECK</>', 'fail' => '<fg=red>FIX</>'];
    $this->table(['', 'Check', 'What to do'], array_map(fn ($r) => [$label[$r['status']], $r['check'], $r['status'] === 'ok' ? '' : $r['detail']], $results));

    $failing = collect($results)->where('status', 'fail')->count();
    $failing ? $this->error("{$failing} item(s) to fix before going live.") : $this->info('Ready to go live.');

    return $failing ? 1 : 0;
})->purpose('Check the app is ready for real customers');

Artisan::command('app:backup', function (App\Services\Backup $backup) {
    $result = $backup->run();
    $this->info(sprintf('Backup saved: %s (%s KB, %d files%s%s)',
        $result['path'],
        number_format($result['size'] / 1024),
        $result['files'],
        $result['database'] ? ', database included' : ', database NOT included: back it up with your database host',
        $result['copied_to'] ? ', copied to '.$result['copied_to'] : '',
    ));
})->purpose('Back up the database, signatures and photos');

Illuminate\Support\Facades\Schedule::command('app:backup')->dailyAt('02:00')->timezone('Asia/Manila');
Illuminate\Support\Facades\Schedule::call(fn () => Illuminate\Support\Facades\Cache::put('heartbeat:scheduler', now()->timestamp, now()->addDay()))
    ->everyFiveMinutes()->name('heartbeat:scheduler');
Illuminate\Support\Facades\Schedule::job(new App\Jobs\QueueHeartbeat)->everyFiveMinutes();
