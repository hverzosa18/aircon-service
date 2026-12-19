<?php

namespace App\Services;

use App\Models\SmsMessage;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/** Things to sort out before (and keep right after) going live. */
class ReadinessCheck
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /** @return list<array{status:string, check:string, detail:string}> */
    public function run(): array
    {
        $production = app()->isProduction();
        $results = [];
        $add = function (string $check, string $status, string $detail = '') use (&$results) {
            $results[] = compact('status', 'check', 'detail');
        };

        // Server
        $add('Running in production mode', $production ? self::OK : self::FAIL, $production ? '' : 'Set APP_ENV=production.');
        $add('Debug mode off', config('app.debug') ? self::FAIL : self::OK, config('app.debug') ? 'Set APP_DEBUG=false. Debug pages show secrets.' : '');
        $https = str_starts_with((string) config('app.url'), 'https://');
        $add('Site address uses HTTPS', $https ? self::OK : self::FAIL, $https ? '' : 'Set APP_URL to your https:// address. SMS links use it.');
        $add('Uploads are reachable', is_link(public_path('storage')) || is_dir(public_path('storage')) ? self::OK : self::FAIL, 'Run php artisan storage:link.');

        // Shop
        $placeholderPhone = config('business.phone') === '0917 000 0000';
        $add('Shop phone set', $placeholderPhone ? self::FAIL : self::OK, $placeholderPhone ? 'Admin > Shop settings.' : '');
        $placeholderMessenger = in_array(config('business.messenger_url'), ['', null, 'https://m.me/'], true);
        $add('Messenger link set', $placeholderMessenger ? self::WARN : self::OK, $placeholderMessenger ? 'Admin > Shop settings, or leave it if you don\'t use Messenger.' : '');

        // Accounts
        $demo = User::where('email', 'like', '%@example.com')->get()->filter(fn (User $u) => Hash::check('password', $u->password));
        $add('No demo logins', $demo->isEmpty() ? self::OK : self::FAIL, $demo->isEmpty() ? '' : 'Delete or change the password of: '.$demo->pluck('email')->implode(', ').'.');
        $realAdmin = User::where('role', 'admin')->where('email', 'not like', '%@example.com')->exists();
        $add('Real admin account', $realAdmin ? self::OK : self::FAIL, $realAdmin ? '' : 'Run php artisan app:create-admin.');
        $techs = Technician::where('is_active', true)->whereNotNull('user_id')->count();
        $add('Technicians can sign in', $techs ? self::OK : self::WARN, $techs ? "{$techs} active" : 'Admin > Technicians: link a login to each technician.');

        // SMS
        $semaphore = config('services.sms.driver') === 'semaphore' && config('services.sms.semaphore_key');
        $add('SMS really sends', $semaphore ? self::OK : self::FAIL, $semaphore ? '' : 'Set SMS_DRIVER=semaphore and SEMAPHORE_API_KEY.');
        $failed = SmsMessage::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count();
        $add('No failed SMS today', $failed ? self::WARN : self::OK, $failed ? "{$failed} failed. See Admin > SMS log." : '');

        // Payments
        if ((float) config('business.deposit_percent') > 0) {
            $key = (string) config('services.payments.paymongo_secret_key');
            $paymongo = config('services.payments.driver') === 'paymongo' && $key !== '' && config('services.payments.paymongo_webhook_secret');
            $add('Online deposits take real payments', $paymongo ? ($production && str_starts_with($key, 'sk_test') ? self::WARN : self::OK) : self::FAIL,
                $paymongo ? (str_starts_with($key, 'sk_test') ? 'Using a PayMongo test key.' : '') : 'Deposits are on: set PAYMENTS_DRIVER=paymongo, PAYMONGO_SECRET_KEY and PAYMONGO_WEBHOOK_SECRET, or set the deposit to 0%.');
        }

        // Background work
        $add('Queue worker running', $this->recent('heartbeat:queue') ? self::OK : self::FAIL,
            config('queue.default') === 'sync' ? 'QUEUE_CONNECTION is sync. Use database and run php artisan queue:work.' : 'No job handled in the last 15 minutes. Run php artisan queue:work (see DEPLOY.md).');
        $add('Scheduler running', $this->recent('heartbeat:scheduler') ? self::OK : self::FAIL, 'Add the cron entry for php artisan schedule:run (see DEPLOY.md).');
        try {
            $stuck = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            $stuck = 0;
        }
        $add('No failed background jobs', $stuck ? self::WARN : self::OK, $stuck ? "{$stuck} failed. Check with php artisan queue:failed." : '');
        $lastBackup = Cache::get('backup:last');
        $add('Backup in the last day', $lastBackup && $lastBackup > now()->subHours(26)->timestamp ? self::OK : self::WARN,
            $lastBackup ? 'Last backup '.now()->createFromTimestamp($lastBackup)->diffForHumans().'.' : 'No backup yet. Run php artisan app:backup.');

        return $results;
    }

    public function problems(): array
    {
        return array_values(array_filter($this->run(), fn ($r) => $r['status'] !== self::OK));
    }

    private function recent(string $key): bool
    {
        $at = Cache::get($key);

        return $at && $at > now()->subMinutes(15)->timestamp;
    }
}
