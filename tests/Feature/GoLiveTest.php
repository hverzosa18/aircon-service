<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Resources\SmsMessages\Pages\ListSmsMessages;
use App\Filament\Resources\SmsMessages\SmsMessageResource;
use App\Jobs\SendSmsMessage;
use App\Models\BasePrice;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Backup;
use App\Services\ReadinessCheck;
use App\Services\Sms\SmsSender;
use App\Support\ShopSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class GoLiveTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@example.com'], ['name' => 'Admin', 'password' => 'password', 'role' => 'admin']);
    }

    // ----- Settings -----

    public function test_admin_saves_shop_settings_and_they_override_config(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/settings')->assertOk()->assertSee('Shop settings');

        Livewire::test(Settings::class)
            ->fillForm([
                'name' => 'Lamig Aircon Services',
                'phone' => '0918 222 3333',
                'messenger_url' => 'https://m.me/lamig',
                'hours' => 'Mon to Sun, 7am to 6pm',
                'service_area' => 'Quezon City',
                'jobs_per_slot' => 2,
                'booking_lead_days' => 2,
                'closed_days' => [],
                'change_cutoff_hours' => 12,
                'deposit_percent' => 30,
                'cleaning_reminder_months' => 6,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        // A fresh request reads them back from the database.
        config(['business.phone' => 'stale', 'business.closed_days' => [0], 'business.deposit_percent' => 0]);
        ShopSettings::apply();

        $this->assertSame('0918 222 3333', config('business.phone'));
        $this->assertSame([], config('business.closed_days'));
        $this->assertSame(30.0, config('business.deposit_percent'));
        $this->assertSame(2, config('business.jobs_per_slot'));
        $this->get('/')->assertSee('0918 222 3333')->assertSee('Lamig Aircon Services');
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Settings::class)
            ->fillForm(['phone' => '', 'deposit_percent' => 150, 'messenger_url' => 'not a url'])
            ->call('save')
            ->assertHasFormErrors(['phone' => 'required', 'deposit_percent', 'messenger_url']);
    }

    // ----- SMS queue -----

    public function test_sms_is_recorded_then_sent_from_the_queue(): void
    {
        Queue::fake();
        app(SmsSender::class)->send('09175551234', 'Hello');

        $message = SmsMessage::sole();
        $this->assertSame('queued', $message->status);
        Queue::assertPushed(SendSmsMessage::class, fn ($job) => $job->message->is($message));

        (new SendSmsMessage($message))->handle(app(SmsSender::class));
        $this->assertSame('sent', $message->fresh()->status);
        $this->assertNotNull($message->fresh()->sent_at);
    }

    public function test_semaphore_failures_are_retried_then_marked_failed(): void
    {
        config(['services.sms.driver' => 'semaphore', 'services.sms.semaphore_key' => 'k']);
        Http::fake(['api.semaphore.co/*' => Http::sequence()
            ->push(['number' => ['The number format is invalid.']], 200)
            ->push('Server error', 500)
            ->push([['message_id' => 1, 'status' => 'Pending']], 200)]);
        Queue::fake();
        app(SmsSender::class)->send('09175551234', 'Hello');
        $message = SmsMessage::sole();
        $job = new SendSmsMessage($message);

        foreach (['did not accept', '500'] as $expected) {
            try {
                $job->handle(app(SmsSender::class));
                $this->fail('Expected the send to fail');
            } catch (\Throwable $e) {
                $this->assertStringContainsString($expected, $message->fresh()->error);
            }
        }
        $job->handle(app(SmsSender::class));
        $this->assertSame('sent', $message->fresh()->status);
        $this->assertSame(3, $message->fresh()->attempts);

        $other = SmsMessage::create(['to' => '0917', 'body' => 'x', 'driver' => 'semaphore', 'status' => 'queued']);
        (new SendSmsMessage($other))->failed(new \RuntimeException('Gave up'));
        $this->assertSame('failed', $other->fresh()->status);
        $this->assertSame(4, $job->tries);
    }

    public function test_a_broken_sms_provider_does_not_break_the_request_on_a_sync_queue(): void
    {
        config(['services.sms.driver' => 'semaphore', 'services.sms.semaphore_key' => 'k', 'queue.default' => 'sync']);
        Http::fake(['api.semaphore.co/*' => Http::response('down', 503)]);

        $this->assertTrue(app(SmsSender::class)->send('09175551234', 'Hello'));
        $this->assertSame('failed', SmsMessage::sole()->status);
    }

    public function test_sms_log_hides_sign_in_codes_and_can_resend_failed_messages(): void
    {
        $this->actingAs($this->admin());
        $code = SmsMessage::create(['to' => '09175551234', 'body' => 'Your shop sign-in code is 123456. It expires in 10 minutes.', 'driver' => 'log', 'status' => 'sent']);
        $failed = SmsMessage::create(['to' => '09175551234', 'body' => 'Booking confirmed', 'driver' => 'log', 'status' => 'failed', 'error' => 'timeout']);

        $this->assertStringNotContainsString('123456', SmsMessageResource::maskedBody($code));
        $this->get('/admin/sms-messages')->assertOk()->assertDontSee('123456')->assertSee('timeout');

        Livewire::test(ListSmsMessages::class)->callTableAction('retry', $failed);
        $this->assertSame('sent', $failed->fresh()->status); // sync queue in tests
    }

    // ----- Security -----

    public function test_security_headers_are_sent(): void
    {
        foreach (['/', '/admin/login', '/tech/login'] as $url) {
            $this->get($url)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public function test_production_seed_has_prices_but_no_demo_logins(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

        $this->assertSame(0, User::count());
        $this->assertGreaterThan(0, BasePrice::count());
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('app:create-admin', ['--email' => 'owner@lamig.ph', '--name' => 'Owner'])
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->expectsOutputToContain('at least 12 characters')
            ->assertFailed();

        $this->artisan('app:create-admin', ['--email' => 'owner@lamig.ph', '--name' => 'Owner'])
            ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
            ->expectsQuestion('Type the password again', 'something else')
            ->assertFailed();

        $this->artisan('app:create-admin', ['--email' => 'owner@lamig.ph', '--name' => 'Owner'])
            ->expectsQuestion('Password (at least 12 characters)', 'correct horse battery')
            ->expectsQuestion('Type the password again', 'correct horse battery')
            ->assertSuccessful();

        $user = User::where('email', 'owner@lamig.ph')->sole();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(password_verify('correct horse battery', $user->password));
    }

    // ----- Readiness, backups, errors -----

    public function test_readiness_check_flags_demo_logins_and_fails_the_command(): void
    {
        $this->seed(DatabaseSeeder::class);

        $problems = collect(app(ReadinessCheck::class)->problems())->keyBy('check');
        $this->assertSame('fail', $problems['No demo logins']['status']);
        $this->assertStringContainsString('admin@example.com', $problems['No demo logins']['detail']);
        $this->assertSame('fail', $problems['Real admin account']['status']);

        $this->artisan('app:check')->expectsOutputToContain('to fix before going live')->assertFailed();

        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $this->get('/admin')->assertOk()->assertSee('Before going live');
    }

    public function test_heartbeats_mark_the_scheduler_and_queue_as_running(): void
    {
        $this->travelTo(now()->setTime(10, 5));
        $this->artisan('schedule:run');

        $checks = collect(app(ReadinessCheck::class)->run())->keyBy('check');
        $this->assertSame('ok', $checks['Scheduler running']['status']);
        $this->assertSame('ok', $checks['Queue worker running']['status']); // sync queue handles the heartbeat job at once
    }

    public function test_backup_zips_the_database_and_signatures_and_prunes_old_ones(): void
    {
        $storage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aircon-backup-test-'.uniqid();
        File::ensureDirectoryExists($storage.'/app/private/signatures');
        File::put($storage.'/app/private/signatures/job1.png', 'png');
        $this->app->useStoragePath($storage);
        config(['filesystems.backup_keep' => 2]);

        try {
            $backup = app(Backup::class);
            foreach (['old-1', 'old-2'] as $name) {
                File::ensureDirectoryExists($backup->directory());
                File::put($backup->directory()."/backup-2020-01-0{$name[-1]}-000000.zip", 'x');
            }

            $result = $backup->run();

            $this->assertFalse($result['database'], 'The in-memory test database cannot be copied; file databases are');
            $zip = new ZipArchive;
            $zip->open($result['path']);
            $this->assertNotFalse($zip->locateName('signatures/job1.png'));
            $zip->close();
            $this->assertCount(2, File::glob($backup->directory().'/backup-*.zip'));
            $this->assertFileDoesNotExist($backup->directory().'/backup-2020-01-01-000000.zip');
        } finally {
            File::deleteDirectory($storage);
        }
    }

    public function test_branded_error_pages(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee("We can't find that page", false)->assertSee('Go to home page');
        $this->get('/receipt/not-a-token')->assertNotFound()->assertSee('Quote and receipt links');
    }
}
