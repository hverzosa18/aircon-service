<?php

namespace Tests\Feature;

use App\Livewire\InquiryForm;
use App\Livewire\PortalLogin;
use App\Livewire\QuoteBooking;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\ServiceType;
use App\Models\SmsMessage;
use App\Models\UnitType;
use App\Models\User;
use App\Services\BookingSlots;
use App\Services\JobService;
use App\Services\Payments\PaymongoGateway;
use App\Services\QuoteService;
use App\Services\ReminderService;
use App\Services\ReportData;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function customer(): Customer
    {
        return Customer::firstOrCreate(['phone' => '09175551234'], ['name' => 'Ana Reyes', 'address' => 'Marikina', 'travel_zone_id' => 2]);
    }

    private function sentQuote(string $service = 'cleaning'): \App\Models\Quote
    {
        $inquiry = Inquiry::create(['customer_id' => $this->customer()->id, 'address' => 'Marikina', 'travel_zone_id' => 2]);
        $inquiry->items()->create([
            'service_type_id' => ServiceType::where('slug', $service)->value('id'),
            'unit_type_id' => UnitType::where('slug', 'window')->value('id'),
            'horsepower' => 1, 'quantity' => 2,
        ]);
        $quote = app(QuoteService::class)->createFromInquiry($inquiry);
        app(QuoteService::class)->send($quote);

        return $quote->fresh();
    }

    private function completedJob(string $service = 'cleaning'): JobOrder
    {
        $job = app(QuoteService::class)->book($this->sentQuote($service), app(BookingSlots::class)->upcoming()->first()['date'], 'morning', null);
        app(JobService::class)->complete($job, 'cash', $job->amountDue());

        return $job->fresh();
    }

    // ----- Reminders -----

    public function test_cleaning_job_schedules_a_reminder_and_repairs_do_not(): void
    {
        $this->completedJob('repair');
        $this->assertSame(0, Reminder::count());

        $this->completedJob('cleaning');
        $reminder = Reminder::sole();
        $this->assertSame(now()->addMonthsNoOverflow(4)->toDateString(), $reminder->due_on->toDateString());
    }

    public function test_customer_interval_and_opt_out_are_respected(): void
    {
        $this->customer()->update(['reminder_interval_months' => 6]);
        $this->completedJob();
        $this->assertSame(now()->addMonthsNoOverflow(6)->toDateString(), Reminder::sole()->due_on->toDateString());

        $this->customer()->update(['reminders_opt_out' => true]);
        $this->completedJob();
        $this->assertSame(0, Reminder::where('status', 'pending')->count(), 'Opted-out customers get no new reminder');
    }

    public function test_due_reminders_are_texted_once_with_a_rebook_link(): void
    {
        $this->completedJob();
        $this->travel(4)->months();
        $this->travel(1)->day();

        $this->artisan('reminders:send')->expectsOutputToContain('1 cleaning reminder(s) sent')->assertSuccessful();
        $this->artisan('reminders:send')->expectsOutputToContain('0 cleaning reminder(s) sent');

        $sms = SmsMessage::where('related_type', (new Reminder)->getMorphClass())->sole();
        $this->assertStringContainsString('/account/link/', $sms->body);
        $this->assertSame('sent', Reminder::sole()->status);
    }

    public function test_rebook_link_signs_in_and_prefills_the_form_then_booking_closes_the_reminder(): void
    {
        $this->completedJob();
        $url = app(ReminderService::class)->rebookUrl($this->customer());
        Reminder::query()->update(['status' => 'sent']);

        $this->get($url)->assertRedirect(route('home', ['repeat' => 1]).'#estimate');
        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();

        $this->withSession(['portal_customer_id' => $this->customer()->id]);
        Livewire::withQueryParams(['repeat' => 1])->test(InquiryForm::class)
            ->assertSet('name', 'Ana Reyes')
            ->assertSet('items.0.quantity', 2)
            ->assertSet('items.0.unit_type_id', (string) UnitType::where('slug', 'window')->value('id'));

        app(QuoteService::class)->book($this->sentQuote(), app(BookingSlots::class)->upcoming()->first()['date'], 'afternoon', null);
        $this->assertSame('booked', Reminder::sole()->status);
    }

    // ----- Deposits -----

    public function test_self_booking_requests_a_deposit_and_paying_it_reduces_the_balance(): void
    {
        config(['business.deposit_percent' => 20]);
        $quote = $this->sentQuote();
        $date = app(BookingSlots::class)->upcoming()->first()['date'];

        Livewire::test(QuoteBooking::class, ['quote' => $quote])
            ->assertSee('Accept and pay deposit')
            ->call('pick', $date, 'morning')
            ->call('book')
            ->assertRedirect(route('payments.fake', Payment::sole()->token));

        $payment = Payment::sole();
        $this->assertEquals(round((float) $quote->total * 0.2), (float) $payment->amount);

        $this->get(route('payments.fake', $payment->token))->assertOk()->assertSee('Test checkout');
        $this->post(route('payments.fake.pay', $payment->token), ['method' => 'gcash'])->assertRedirect($quote->publicUrl().'?paid=1');
        $this->post(route('payments.fake.pay', $payment->token), ['method' => 'gcash']); // repeat is harmless

        $job = $quote->fresh()->jobOrder;
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, SmsMessage::where('related_type', $payment->getMorphClass())->count());
        $this->assertSame(round((float) $job->amountDue() - (float) $payment->amount, 2), $job->balanceDue());
    }

    public function test_no_deposit_when_deposits_are_off(): void
    {
        Livewire::test(QuoteBooking::class, ['quote' => $this->sentQuote()])
            ->call('pick', app(BookingSlots::class)->upcoming()->first()['date'], 'morning')
            ->call('book')
            ->assertNoRedirect();

        $this->assertSame(0, Payment::count());
    }

    public function test_paymongo_checkout_and_signed_webhook(): void
    {
        config([
            'business.deposit_percent' => 20,
            'services.payments.driver' => 'paymongo',
            'services.payments.paymongo_secret_key' => 'sk_test_x',
            'services.payments.paymongo_webhook_secret' => 'whsk_test',
        ]);
        Http::fake(['api.paymongo.com/*' => Http::response(['data' => ['id' => 'cs_123', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_123']]])]);

        $job = app(QuoteService::class)->book($this->sentQuote(), app(BookingSlots::class)->upcoming()->first()['date'], 'morning', null);
        $payment = app(\App\Services\Payments\PaymentService::class)->requestDeposit($job);

        Http::assertSent(fn ($r) => $r['data']['attributes']['line_items'][0]['amount'] === (int) round((float) $payment->amount * 100)
            && $r['data']['attributes']['reference_number'] === $payment->token);
        $this->assertSame('https://checkout.paymongo.com/cs_123', $payment->checkout_url);

        $body = json_encode(['data' => ['attributes' => [
            'type' => 'checkout_session.payment.paid',
            'data' => ['id' => 'cs_123', 'attributes' => ['reference_number' => $payment->token, 'payments' => [['attributes' => ['source' => ['type' => 'gcash']]]]]],
        ]]]);
        $t = time();

        $this->call('POST', '/webhooks/paymongo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => "t={$t},te=bad,li="], $body)->assertStatus(400);
        $this->assertSame('pending', $payment->fresh()->status);

        $sig = hash_hmac('sha256', $t.'.'.$body, 'whsk_test');
        $this->call('POST', '/webhooks/paymongo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => "t={$t},te={$sig},li="], $body)->assertNoContent();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('gcash', $payment->fresh()->method);
    }

    public function test_signature_check_rejects_stale_timestamps(): void
    {
        $t = time() - 3600;
        $sig = hash_hmac('sha256', $t.'.{}', 'secret');
        $this->assertFalse(PaymongoGateway::verifySignature("t={$t},te={$sig}", '{}', 'secret'));
    }

    public function test_test_checkout_is_unavailable_in_production(): void
    {
        config(['business.deposit_percent' => 20]);
        $job = app(QuoteService::class)->book($this->sentQuote(), app(BookingSlots::class)->upcoming()->first()['date'], 'morning', null);
        $payment = app(\App\Services\Payments\PaymentService::class)->requestDeposit($job);

        $this->app['env'] = 'production';
        $this->get(route('payments.fake', $payment->token))->assertNotFound();
    }

    // ----- Portal -----

    public function test_portal_login_with_sms_code(): void
    {
        $this->customer();
        $this->get('/account')->assertRedirect('/account/login');

        $component = Livewire::test(PortalLogin::class)->set('phone', '+63 917 555 1234')->call('sendCode')->assertSet('codeSent', true)->assertSee('+63 917 555 1234');
        preg_match('/code is (\d{6})/', SmsMessage::latest('id')->first()->body, $m);

        $component->set('code', '000000')->call('verify')->assertHasErrors('code');
        $component->set('code', $m[1])->call('verify')->assertRedirect(route('portal.account'));
    }

    public function test_unknown_numbers_get_the_same_answer_but_no_sms(): void
    {
        Livewire::test(PortalLogin::class)->set('phone', '09990000000')->call('sendCode')->assertSet('codeSent', true);
        $this->assertSame(0, SmsMessage::count());
    }

    public function test_code_requests_are_rate_limited(): void
    {
        $this->customer();
        foreach (range(1, 3) as $i) {
            Livewire::test(PortalLogin::class)->set('phone', '09175551234')->call('sendCode')->assertHasNoErrors();
        }
        Livewire::test(PortalLogin::class)->set('phone', '09175551234')->call('sendCode')->assertHasErrors('phone');
    }

    public function test_account_page_shows_bookings_receipts_and_saves_reminder_settings(): void
    {
        $done = $this->completedJob();
        $upcoming = app(QuoteService::class)->book($this->sentQuote(), app(BookingSlots::class)->upcoming()->last()['date'], 'morning', null);

        $this->withSession(['portal_customer_id' => $this->customer()->id])
            ->get('/account')
            ->assertOk()
            ->assertSee($upcoming->number)
            ->assertSee($done->receiptUrl(), false)
            ->assertSee('Next reminder');

        $this->withSession(['portal_customer_id' => $this->customer()->id])
            ->post('/account/reminders', ['reminders' => 'on', 'interval' => 6])->assertRedirect();
        $this->assertSame($done->completed_at->copy()->addMonthsNoOverflow(6)->toDateString(), Reminder::where('status', 'pending')->sole()->due_on->toDateString());

        $this->withSession(['portal_customer_id' => $this->customer()->id])
            ->post('/account/reminders', ['reminders' => 'off']);
        $this->assertTrue($this->customer()->fresh()->reminders_opt_out);
        $this->assertSame(0, Reminder::where('status', 'pending')->count());
    }

    // ----- Reports -----

    public function test_report_numbers(): void
    {
        config(['business.deposit_percent' => 20]);
        $first = $this->completedJob();
        $second = app(QuoteService::class)->book($this->sentQuote('repair'), app(BookingSlots::class)->upcoming()->first()['date'], 'afternoon', null);
        app(\App\Services\Payments\PaymentService::class)->markPaid(app(\App\Services\Payments\PaymentService::class)->requestDeposit($second), 'gcash');
        $deposit = (float) Payment::sole()->amount;

        $report = new ReportData(now()->startOfMonth(), now());

        $this->assertSame(round((float) $first->amount_paid + $deposit, 2), round($report->collected(), 2));
        $this->assertSame(1, $report->jobsCompleted());
        $this->assertSame(['inquiries' => 2, 'booked' => 2, 'rate' => 100.0], $report->conversion());
        $this->assertSame('General cleaning', $report->services()->first()['service']);
        $this->assertSame(2, $report->services()->first()['units']);
        $this->assertEquals(round($report->collected(), 2), round($report->weekly()->sum('amount'), 2));
    }

    public function test_admin_pages_for_phase_three_load(): void
    {
        $this->completedJob();
        $this->actingAs(User::where('email', 'admin@example.com')->first());

        $this->get('/admin/reports')->assertOk()->assertSee('Reports');
        $this->get('/admin/reminders')->assertOk();
        $this->get('/admin/payments')->assertOk();
        $this->get('/admin/customers')->assertOk();
    }
}
