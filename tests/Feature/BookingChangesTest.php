<?php

namespace Tests\Feature;

use App\Filament\Resources\JobOrders\JobOrderResource;
use App\Filament\Resources\JobOrders\Pages\EditJobOrder;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Livewire\QuoteBooking;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Payment;
use App\Models\ServiceType;
use App\Models\SmsMessage;
use App\Models\UnitType;
use App\Models\User;
use App\Services\BookingChangeException;
use App\Services\BookingChanges;
use App\Services\BookingSlots;
use App\Services\JobService;
use App\Services\Payments\PaymentService;
use App\Services\QuoteService;
use App\Services\ReportData;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class BookingChangesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function bookedJob(?string $date = null, string $slot = 'morning', string $by = 'customer'): JobOrder
    {
        $customer = Customer::firstOrCreate(['phone' => '09175551234'], ['name' => 'Ana Reyes', 'address' => 'Marikina', 'travel_zone_id' => 2]);
        $inquiry = Inquiry::create(['customer_id' => $customer->id, 'address' => 'Marikina', 'travel_zone_id' => 2]);
        $inquiry->items()->create([
            'service_type_id' => ServiceType::where('slug', 'cleaning')->value('id'),
            'unit_type_id' => UnitType::where('slug', 'window')->value('id'),
            'horsepower' => 1, 'quantity' => 2,
        ]);
        $quotes = app(QuoteService::class);
        $quote = $quotes->createFromInquiry($inquiry);
        $quotes->send($quote);

        return $quotes->book($quote->fresh(), $date ?? $this->days()[0], $slot, null, true, $by);
    }

    /** Open booking dates, soonest first. */
    private function days(): array
    {
        return app(BookingSlots::class)->upcoming()->pluck('date')->all();
    }

    private function paidDeposit(JobOrder $job, float $amount = 500): Payment
    {
        $payments = app(PaymentService::class);
        $payment = $payments->requestDeposit($job, $amount);
        $payments->markPaid($payment, 'gcash');

        return $payment->fresh();
    }

    // ----- Customer changes -----

    public function test_customer_reschedules_from_the_quote_page(): void
    {
        $job = $this->bookedJob();
        $newDate = $this->days()[2];

        Livewire::test(QuoteBooking::class, ['quote' => $job->quote])
            ->assertSee('Reschedule')
            ->call('startReschedule')
            ->assertSet('changing', true)
            ->call('pick', $newDate, 'afternoon')
            ->call('reschedule')
            ->assertHasNoErrors()
            ->assertSet('changing', false);

        $job->refresh();
        $this->assertSame($newDate, $job->scheduled_date->toDateString());
        $this->assertSame('afternoon', $job->slot);
        $this->assertSame(1, $job->reschedule_count);
        $this->assertStringContainsString('is now on', SmsMessage::latest('id')->first()->body);
    }

    public function test_customer_cannot_take_a_full_slot(): void
    {
        config(['business.jobs_per_slot' => 1]);
        $target = $this->days()[1];
        $this->bookedJob($target, 'morning');
        $job = $this->bookedJob($this->days()[0]);

        Livewire::test(QuoteBooking::class, ['quote' => $job->quote])
            ->call('startReschedule')
            ->call('pick', $target, 'morning')
            ->call('reschedule')
            ->assertHasErrors('period');

        $this->assertSame($this->days()[0], $job->fresh()->scheduled_date->toDateString());

        // The office can still overbook.
        app(BookingChanges::class)->reschedule($job, $target, 'morning', 'admin');
        $this->assertSame($target, $job->fresh()->scheduled_date->toDateString());
    }

    public function test_online_changes_stop_at_the_cutoff(): void
    {
        $job = $this->bookedJob();
        $start = Carbon::parse($job->scheduled_date->toDateString().' 08:00', 'Asia/Manila');

        $this->travelTo($start->copy()->subHours(25));
        $this->assertTrue(app(BookingChanges::class)->customerCanChange($job));

        $this->travelTo($start->copy()->subHours(23));
        $this->assertFalse(app(BookingChanges::class)->customerCanChange($job));
        Livewire::test(QuoteBooking::class, ['quote' => $job->quote])->assertDontSee('Reschedule')->assertSee('To change this booking, call');

        $this->expectException(BookingChangeException::class);
        app(BookingChanges::class)->cancel($job, 'customer');
    }

    public function test_customer_cancels_and_a_paid_deposit_becomes_refund_due(): void
    {
        config(['business.jobs_per_slot' => 1]);
        $job = $this->bookedJob();
        $deposit = $this->paidDeposit($job);
        $this->assertSame(0, app(BookingSlots::class)->upcoming()->first()['slots']['morning']);

        Livewire::test(QuoteBooking::class, ['quote' => $job->quote])
            ->call('cancelBooking')
            ->assertSee('Booking cancelled')
            ->assertSee('will be refunded');

        $job->refresh();
        $this->assertSame('cancelled', $job->status);
        $this->assertSame('customer', $job->cancelled_by);
        $this->assertSame('paid', $deposit->fresh()->status);
        $this->assertSame(1, PaymentService::refundsDueQuery()->count());
        $this->assertStringContainsString('will be refunded', SmsMessage::latest('id')->first()->body);
        $this->assertSame(1, app(BookingSlots::class)->upcoming()->first()['slots']['morning'], 'Slot is free again');
    }

    public function test_cancelling_drops_unpaid_checkouts_and_blocks_completion(): void
    {
        $job = $this->bookedJob();
        $pending = app(PaymentService::class)->requestDeposit($job, 300);

        app(BookingChanges::class)->cancel($job->fresh(), 'admin', 'Customer moved away');

        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->get(route('payments.show', $pending->token))->assertOk()->assertSee('no longer active');

        $this->expectException(\RuntimeException::class);
        app(JobService::class)->complete($job->fresh(), 'cash', 100);
    }

    public function test_money_arriving_after_cancellation_is_flagged_for_refund(): void
    {
        $job = $this->bookedJob();
        $payment = app(PaymentService::class)->requestDeposit($job, 300);
        app(BookingChanges::class)->cancel($job, 'admin');

        app(PaymentService::class)->markPaid($payment->fresh(), 'gcash'); // customer had the checkout open

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, PaymentService::refundsDueQuery()->count());
        $this->assertStringContainsString('We will refund it', SmsMessage::latest('id')->first()->body);
    }

    // ----- Deposit links from the office -----

    public function test_office_sends_a_deposit_link_for_any_job(): void
    {
        $job = $this->bookedJob(by: 'admin'); // deposits are off in the shop settings
        $payments = app(PaymentService::class);

        $payment = $payments->requestDeposit($job, 750);
        $this->assertTrue($payments->sendDepositLink($payment));
        $this->assertEquals(750, (float) $payment->amount);
        $this->assertSame($payment->id, $payments->requestDeposit($job, 999)->id, 'One open deposit per job');

        $link = route('payments.show', $payment->token);
        $this->assertStringContainsString($link, SmsMessage::latest('id')->first()->body);
        $this->get($link)->assertRedirect($payment->checkout_url);

        $payments->markPaid($payment, 'paymaya');
        $this->get($link)->assertOk()->assertSee('Deposit received');
        $this->assertEquals(round((float) $job->amountDue() - 750, 2), $job->fresh()->balanceDue());
    }

    // ----- Refunds -----

    public function test_refund_through_the_gateway_and_manually(): void
    {
        $payments = app(PaymentService::class);
        $first = $this->paidDeposit($this->bookedJob());

        $refunded = $payments->refund($first, 'Booking cancelled');
        $this->assertSame('refunded', $refunded->status);
        $this->assertStringStartsWith('fake_ref_', $refunded->refund_reference);
        $this->assertStringContainsString('We refunded your PHP 500.00', SmsMessage::latest('id')->first()->body);
        $this->assertSame(0.0, $first->jobOrder->fresh()->depositPaid());

        $second = $this->paidDeposit($this->bookedJob($this->days()[1]));
        $payments->refund($second, 'Sent back by GCash', 'GC-123456');
        $this->assertSame('GC-123456', $second->fresh()->refund_reference);

        $this->expectException(\RuntimeException::class);
        $payments->refund($second->fresh(), 'again');
    }

    public function test_paymongo_refund_uses_the_payment_id_from_the_webhook(): void
    {
        config(['services.payments.driver' => 'paymongo', 'services.payments.paymongo_secret_key' => 'sk_test_x']);
        Http::fake([
            'api.paymongo.com/v1/checkout_sessions' => Http::response(['data' => ['id' => 'cs_1', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_1']]]),
            'api.paymongo.com/refunds' => Http::response(['data' => ['id' => 'ref_abc']]),
        ]);
        $payments = app(PaymentService::class);
        $payment = $payments->requestDeposit($this->bookedJob(), 600);
        $payments->markPaid($payment, 'gcash', 'pay_xyz');

        $payments->refund($payment->fresh(), 'Booking cancelled');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/refunds')
            && $r['data']['attributes']['payment_id'] === 'pay_xyz'
            && $r['data']['attributes']['amount'] === 60000);
        $this->assertSame('ref_abc', $payment->fresh()->refund_reference);
    }

    public function test_paymongo_refund_without_payment_id_fails_safely(): void
    {
        config(['services.payments.driver' => 'paymongo', 'services.payments.paymongo_secret_key' => 'sk_test_x']);
        Http::fake(['api.paymongo.com/*' => Http::response(['data' => ['id' => 'cs_1', 'attributes' => ['checkout_url' => 'https://x']]])]);
        $payments = app(PaymentService::class);
        $payment = $payments->requestDeposit($this->bookedJob(), 600);
        $payments->markPaid($payment, 'gcash');

        try {
            $payments->refund($payment->fresh(), 'x');
            $this->fail('Expected an exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('PayMongo dashboard', $e->getMessage());
        }
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_reports_subtract_refunds_when_they_happen(): void
    {
        $payment = $this->paidDeposit($this->bookedJob(), 500);
        $paidOn = now()->copy();

        $this->travel(10)->days();
        app(PaymentService::class)->refund($payment, 'cancelled');

        $paidPeriod = new ReportData($paidOn->copy()->startOfDay(), $paidOn->copy()->endOfDay());
        $this->assertEquals(500, $paidPeriod->collectedOnline(), 'Past periods keep the money they received');

        $both = new ReportData($paidOn->copy()->startOfDay(), now());
        $this->assertEquals(500, $both->receivedOnline());
        $this->assertEquals(500, $both->refunded());
        $this->assertEquals(0, $both->collectedOnline());
        $this->assertEquals(0, round($both->weekly()->sum('amount'), 2));
    }

    // ----- Admin and portal pages -----

    public function test_admin_and_portal_pages_load(): void
    {
        $job = $this->bookedJob();
        $this->paidDeposit($job);
        app(BookingChanges::class)->cancel($job, 'customer');

        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $this->get(JobOrderResource::getUrl('edit', ['record' => $job]))->assertOk()->assertSee('Refund deposit');
        $this->get('/admin/payments')->assertOk()->assertSee('Refund due');

        $this->withSession(['portal_customer_id' => $job->customer_id])->get('/account')->assertOk()->assertSee('Cancelled');
    }

    public function test_admin_actions_on_the_job_page(): void
    {
        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $job = $this->bookedJob(by: 'admin');
        $newDate = $this->days()[3];

        Livewire::test(EditJobOrder::class, ['record' => $job->getRouteKey()])
            ->callAction('requestDeposit', ['amount' => 400])
            ->assertHasNoActionErrors()
            ->callAction('reschedule', ['scheduled_date' => $newDate, 'slot' => 'afternoon'])
            ->assertHasNoActionErrors();

        $job->refresh();
        $this->assertSame($newDate, $job->scheduled_date->toDateString());
        $deposit = Payment::sole();
        $this->assertEquals(400, (float) $deposit->amount);
        app(PaymentService::class)->markPaid($deposit, 'gcash');

        Livewire::test(EditJobOrder::class, ['record' => $job->getRouteKey()])
            ->callAction('cancelJob', ['reason' => 'Unit replaced', 'refund' => false])
            ->assertHasNoActionErrors()
            ->assertActionVisible('refundDeposit')
            ->callAction('refundDeposit', ['how' => 'manual', 'reference' => 'GC-999', 'note' => 'Sent by GCash'])
            ->assertHasNoActionErrors();

        $this->assertSame('cancelled', $job->fresh()->status);
        $this->assertSame('Unit replaced', $job->fresh()->cancel_reason);
        $this->assertSame('refunded', $deposit->fresh()->status);
        $this->assertSame('GC-999', $deposit->fresh()->refund_reference);
    }

    public function test_cancel_with_refund_and_refund_from_the_payments_list(): void
    {
        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $first = $this->bookedJob();
        $firstDeposit = $this->paidDeposit($first);

        Livewire::test(EditJobOrder::class, ['record' => $first->getRouteKey()])
            ->callAction('cancelJob', ['reason' => 'No access to the unit', 'refund' => true])
            ->assertHasNoActionErrors();
        $this->assertSame('refunded', $firstDeposit->fresh()->status);

        $second = $this->bookedJob($this->days()[1]);
        $secondDeposit = $this->paidDeposit($second);
        app(BookingChanges::class)->cancel($second, 'customer');

        Livewire::test(ListPayments::class)
            ->filterTable('refund_due', true)
            ->assertCanSeeTableRecords([$secondDeposit])
            ->assertCanNotSeeTableRecords([$firstDeposit])
            ->callTableAction('refund', $secondDeposit, ['how' => 'gateway', 'note' => 'Cancelled'])
            ->assertHasNoTableActionErrors();

        $this->assertSame('refunded', $secondDeposit->fresh()->status);
        $this->assertSame(0, PaymentService::refundsDueQuery()->count());
    }
}
