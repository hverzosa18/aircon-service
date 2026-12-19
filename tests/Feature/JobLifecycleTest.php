<?php

namespace Tests\Feature;

use App\Livewire\InquiryForm;
use App\Models\BasePrice;
use App\Models\Inquiry;
use App\Models\JobOrderExtra;
use App\Models\ServiceType;
use App\Models\SmsMessage;
use App\Models\TravelZone;
use App\Models\UnitType;
use App\Services\QuoteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class JobLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_home_page_shows_services_and_form(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Get an instant estimate')
            ->assertSee('General cleaning')
            ->assertSeeLivewire(InquiryForm::class);
    }

    public function test_form_validates_required_fields(): void
    {
        Livewire::test(InquiryForm::class)
            ->call('submit')
            ->assertHasErrors(['name', 'phone', 'address', 'travel_zone_id']);
    }

    public function test_customer_submits_inquiry_and_admin_books_it(): void
    {
        $split = UnitType::where('slug', 'split')->value('id');
        $cleaning = ServiceType::where('slug', 'cleaning')->value('id');
        $zone = TravelZone::where('fee', 200)->value('id');

        Livewire::test(InquiryForm::class)
            ->set('items.0.service_type_id', (string) $cleaning)
            ->set('items.0.unit_type_id', (string) $split)
            ->set('items.0.horsepower', '1')
            ->set('items.0.quantity', 2)
            ->set('travel_zone_id', (string) $zone)
            ->set('name', 'Ana Reyes')
            ->set('phone', '+63 917 555 1234')
            ->set('address', '12 Mabini St, Marikina')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('submittedTotal', 3200.0); // 2 x 1500 + 200

        $inquiry = Inquiry::with('customer', 'items')->sole();
        $this->assertSame('09175551234', $inquiry->customer->phone);
        $this->assertCount(1, $inquiry->items);

        $service = app(QuoteService::class);
        $quote = $service->createFromInquiry($inquiry);
        $this->assertSame('3200.00', $quote->total);
        $this->assertSame('quoted', $inquiry->fresh()->status);

        // Price table changes don't affect the saved quote.
        BasePrice::query()->update(['amount' => 9999]);
        $this->assertSame('3200.00', $quote->fresh()->total);

        $job = $service->book($quote, today()->addDay()->toDateString(), 'morning', null);
        $this->assertSame('booked', $inquiry->fresh()->status);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertNotNull($job->fresh()->confirmation_sent_at);
        $this->assertCount(6, $job->checklist);
        $this->assertSame(1, SmsMessage::where('related_type', $job->getMorphClass())->count());

        // On-site charges only count once the customer approves them.
        JobOrderExtra::create(['job_order_id' => $job->id, 'description' => 'Capacitor', 'quantity' => 1, 'unit_price' => 850]);
        $this->assertSame(3200.0, $job->fresh()->amountDue());

        JobOrderExtra::first()->update(['approved' => true]);
        $this->assertSame(4050.0, $job->fresh()->amountDue());
    }

    public function test_repeat_inquiry_reuses_customer_by_phone(): void
    {
        $zone = TravelZone::first()->id;

        foreach (['0917 555 1234', '+639175551234'] as $phone) {
            Livewire::test(InquiryForm::class)
                ->set('travel_zone_id', (string) $zone)
                ->set('name', 'Ana Reyes')
                ->set('phone', $phone)
                ->set('address', 'Marikina')
                ->call('submit')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, Inquiry::count());
        $this->assertSame(1, \App\Models\Customer::count());
    }

    public function test_admin_pages_load(): void
    {
        $this->actingAs(\App\Models\User::first());

        foreach (['inquiries', 'quotes', 'job-orders', 'customers', 'technicians', 'base-prices', 'service-types', 'unit-types', 'add-ons', 'travel-zones', 'discounts'] as $resource) {
            $this->get("/admin/{$resource}")->assertOk();
        }

        foreach (['inquiries', 'quotes', 'job-orders'] as $resource) {
            $this->get("/admin/{$resource}/create")->assertOk();
        }

        $this->get('/admin')->assertOk();
    }
}
