<?php

namespace Tests\Feature;

use App\Livewire\QuoteBooking;
use App\Livewire\TechJob;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\JobOrder;
use App\Models\Quote;
use App\Models\SmsMessage;
use App\Models\Technician;
use App\Models\User;
use App\Services\BookingSlots;
use App\Services\QuoteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG, as a signature pad would send. */
    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    private function sentQuote(): Quote
    {
        $customer = Customer::create(['name' => 'Ana Reyes', 'phone' => '09175551234', 'address' => 'Marikina']);
        $inquiry = Inquiry::create(['customer_id' => $customer->id, 'address' => 'Marikina']);
        $inquiry->items()->create(['service_type_id' => 1, 'unit_type_id' => 2, 'horsepower' => 1, 'quantity' => 1]);

        $quote = app(QuoteService::class)->createFromInquiry($inquiry);
        app(QuoteService::class)->send($quote);

        return $quote->fresh();
    }

    private function nextOpenDay(): string
    {
        return app(BookingSlots::class)->upcoming()->first()['date'];
    }

    public function test_quote_sms_links_to_the_customer_page(): void
    {
        $quote = $this->sentQuote();

        $this->assertStringContainsString($quote->publicUrl(), SmsMessage::latest('id')->first()->body);
        $this->get($quote->publicUrl())->assertOk()->assertSee($quote->number)->assertSee('Pick a date and time');
        $this->get('/quote/not-a-real-token')->assertNotFound();
    }

    public function test_customer_books_an_open_slot(): void
    {
        $quote = $this->sentQuote();
        $date = $this->nextOpenDay();

        Livewire::test(QuoteBooking::class, ['quote' => $quote])
            ->call('pick', $date, 'afternoon')
            ->call('book')
            ->assertHasNoErrors()
            ->assertSee("You're booked", false);

        $job = $quote->fresh()->jobOrder;
        $this->assertSame('customer', $job->booked_by);
        $this->assertSame($date, $job->scheduled_date->toDateString());
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertNotNull($job->confirmation_sent_at);
    }

    public function test_full_slots_cannot_be_booked(): void
    {
        $quote = $this->sentQuote();
        $date = $this->nextOpenDay();
        $capacity = app(BookingSlots::class)->capacity();

        foreach (range(1, $capacity) as $i) {
            JobOrder::create(['customer_id' => $quote->customer_id, 'scheduled_date' => $date, 'slot' => 'morning']);
        }

        $this->assertSame(0, app(BookingSlots::class)->upcoming()->first()['slots']['morning']);

        Livewire::test(QuoteBooking::class, ['quote' => $quote])
            ->call('pick', $date, 'morning')
            ->call('book')
            ->assertHasErrors('period');

        $this->assertNull($quote->fresh()->jobOrder);
    }

    public function test_closed_days_are_not_offered(): void
    {
        $dates = app(BookingSlots::class)->upcoming()->pluck('date');

        $this->assertTrue($dates->every(fn ($d) => ! \Illuminate\Support\Carbon::parse($d)->isSunday()));
    }

    public function test_technicians_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(User::where('role', 'technician')->first())->get('/admin')->assertForbidden();
        $this->actingAs(User::where('email', 'admin@example.com')->first())->get('/admin')->assertOk();
    }

    public function test_tech_area_requires_login_and_only_shows_own_jobs(): void
    {
        $this->get('/tech')->assertRedirect('/tech/login');

        [$juan, $mark] = Technician::with('user')->orderBy('id')->take(2)->get();
        $quote = $this->sentQuote();
        $job = app(QuoteService::class)->book($quote, $this->nextOpenDay(), 'morning', $juan->id);

        $this->actingAs($juan->user)->get('/tech')->assertOk()->assertSee($job->number);
        $this->actingAs($juan->user)->get("/tech/jobs/{$job->id}")->assertOk()->assertSee('Checklist');
        $this->actingAs($mark->user)->get('/tech')->assertOk()->assertDontSee($job->number);
        $this->actingAs($mark->user)->get("/tech/jobs/{$job->id}")->assertForbidden();
    }

    public function test_technician_login_form(): void
    {
        $this->post('/tech/login', ['email' => 'juan@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/tech/login', ['email' => 'juan@example.com', 'password' => 'password'])->assertRedirect('/tech');
    }

    public function test_on_site_charges_need_a_signature_then_job_completes_with_receipt(): void
    {
        $tech = Technician::with('user')->first();
        $job = app(QuoteService::class)->book($this->sentQuote(), $this->nextOpenDay(), 'morning', $tech->id);
        $quoted = (float) $job->quoted_total;

        $this->actingAs($tech->user);

        $component = Livewire::test(TechJob::class, ['job' => $job])
            ->call('start')
            ->call('toggleTask', 0)
            ->set('extraDescription', 'Run capacitor 35uF')
            ->set('extraQuantity', '1')
            ->set('extraUnitPrice', '850')
            ->call('addExtra')
            ->assertHasNoErrors()
            ->set('extraDescription', 'Fan motor')
            ->set('extraUnitPrice', '2500')
            ->call('addExtra');

        $job->refresh();
        $this->assertSame('in_progress', $job->status);
        $this->assertTrue($job->checklist[0]['done']);
        $this->assertSame($quoted, $job->amountDue(), 'Unapproved charges are not due');

        // Customer declines the fan motor, then signs for the capacitor.
        $fan = $job->extras()->where('description', 'Fan motor')->first();
        $component->call('removeExtra', $fan->id)
            ->call('approveExtras')
            ->assertHasErrors('approvalSignature')
            ->set('approvalSignature', self::SIGNATURE)
            ->call('approveExtras')
            ->assertHasNoErrors();

        $job->refresh();
        $this->assertSame($quoted + 850, $job->amountDue());
        $this->assertNotNull($job->extras_approved_at);
        Storage::disk('local')->assertExists($job->extras_signature_path);

        // A pending charge added after approval is dropped on completion.
        $component->set('extraDescription', 'Late add')->set('extraUnitPrice', '100')->call('addExtra')
            ->set('paymentMethod', 'gcash')
            ->set('amountPaid', (string) ($quoted + 850))
            ->set('completionSignature', self::SIGNATURE)
            ->call('complete')
            ->assertHasNoErrors()
            ->assertSee('Open receipt');

        $job->refresh();
        $this->assertSame('completed', $job->status);
        $this->assertStringStartsWith('AR-', $job->receipt_number);
        $this->assertSame(0, $job->pendingExtras()->count());
        $this->assertSame($quoted + 850, $job->amountDue());
        $this->assertSame('closed', $job->quote->inquiry->status);
        $this->assertStringContainsString($job->receiptUrl(), SmsMessage::latest('id')->first()->body);

        $this->get($job->receiptUrl())->assertOk()->assertSee($job->receipt_number)->assertSee('Run capacitor 35uF')->assertDontSee('Fan motor');
    }

    public function test_admin_edit_pages_load_with_phase_two_fields(): void
    {
        $job = app(QuoteService::class)->book($this->sentQuote(), $this->nextOpenDay(), 'morning', null, true, 'customer');
        app(\App\Services\JobService::class)->complete($job, 'cash', (float) $job->quoted_total);

        $this->actingAs(User::where('email', 'admin@example.com')->first());

        $this->get("/admin/quotes/{$job->quote_id}/edit")->assertOk()->assertSee($job->quote->publicUrl());
        $this->get("/admin/job-orders/{$job->id}/edit")->assertOk()->assertSee($job->fresh()->receipt_number);
        $this->get('/admin/technicians')->assertOk()->assertSee('juan@example.com');
    }

    public function test_receipt_is_hidden_until_job_is_completed(): void
    {
        $job = app(QuoteService::class)->book($this->sentQuote(), $this->nextOpenDay(), 'morning', null);

        $this->get($job->receiptUrl())->assertNotFound();
    }

    public function test_invalid_signature_data_is_rejected(): void
    {
        $tech = Technician::with('user')->first();
        $job = app(QuoteService::class)->book($this->sentQuote(), $this->nextOpenDay(), 'morning', $tech->id);
        $job->extras()->create(['description' => 'Part', 'quantity' => 1, 'unit_price' => 100]);

        $this->actingAs($tech->user);
        Livewire::test(TechJob::class, ['job' => $job])
            ->set('approvalSignature', 'data:image/png;base64,bm90LWEtcG5n')
            ->call('approveExtras')
            ->assertHasErrors('approvalSignature');

        $this->assertSame(1, $job->pendingExtras()->count());
    }
}
