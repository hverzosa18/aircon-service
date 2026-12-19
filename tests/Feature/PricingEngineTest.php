<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\JobOrder;
use App\Services\PricingEngine;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function item(string $service, string $unit, float $hp, int $qty = 1): array
    {
        return [
            'service_type_id' => \App\Models\ServiceType::where('slug', $service)->value('id'),
            'unit_type_id' => \App\Models\UnitType::where('slug', $unit)->value('id'),
            'horsepower' => $hp,
            'quantity' => $qty,
        ];
    }

    public function test_base_price_is_service_times_unit_times_hp(): void
    {
        $result = app(PricingEngine::class)->estimate([$this->item('cleaning', 'split', 1.5)]);

        $this->assertSame(1650.0, $result->subtotal());
        $this->assertSame(1650.0, $result->total());
    }

    public function test_hp_not_in_table_uses_next_bigger_size(): void
    {
        $engine = app(PricingEngine::class);

        $this->assertSame(
            $engine->estimate([$this->item('cleaning', 'split', 1.5)])->total(),
            $engine->estimate([$this->item('cleaning', 'split', 1.25)])->total(),
        );
    }

    public function test_unpriced_combination_is_reported_not_charged(): void
    {
        $result = app(PricingEngine::class)->estimate([$this->item('cleaning', 'floor-mounted', 10)]);

        $this->assertTrue($result->isEmpty());
        $this->assertCount(1, $result->unpriced);
    }

    public function test_travel_fee_and_best_multi_unit_discount_apply(): void
    {
        $zoneB = \App\Models\TravelZone::where('fee', 200)->value('id');
        $result = app(PricingEngine::class)->estimate([$this->item('cleaning', 'window', 1, 5)], $zoneB);

        // 5 x 1000 = 5000, +200 travel, -15% (5+ units beats 3+) = 750
        $this->assertSame(5000.0, $result->subtotal());
        $this->assertSame(200.0, $result->travelFee());
        $this->assertSame(750.0, $result->discountTotal());
        $this->assertSame(4450.0, $result->total());
    }

    public function test_promo_code_is_case_insensitive_and_invalid_codes_are_flagged(): void
    {
        $engine = app(PricingEngine::class);

        $this->assertSame(100.0, $engine->estimate([$this->item('cleaning', 'split', 1)], null, 'cool100')->discountTotal());

        $invalid = $engine->estimate([$this->item('cleaning', 'split', 1)], null, 'NOPE');
        $this->assertTrue($invalid->promoInvalid);
        $this->assertSame(0.0, $invalid->discountTotal());
    }

    public function test_repeat_customer_discount_needs_a_completed_job(): void
    {
        $customer = Customer::create(['name' => 'Ana', 'phone' => '09170000001']);
        $engine = app(PricingEngine::class);

        $this->assertSame(0.0, $engine->estimate([$this->item('cleaning', 'split', 1)], null, null, $customer)->discountTotal());

        JobOrder::create(['customer_id' => $customer->id, 'scheduled_date' => today(), 'slot' => 'morning', 'status' => 'completed']);

        // 5% of 1500
        $this->assertSame(75.0, $engine->estimate([$this->item('cleaning', 'split', 1)], null, null, $customer)->discountTotal());
    }

    public function test_repairs_are_priced_at_the_diagnostic_fee(): void
    {
        $result = app(PricingEngine::class)->estimate([$this->item('repair', 'split', 1)]);

        $this->assertTrue($result->hasDiagnostic);
        $this->assertSame(700.0, $result->total());
        $this->assertStringContainsString('diagnostic fee', $result->lines[0]['description']);
    }

    public function test_phone_numbers_are_normalised(): void
    {
        $this->assertSame('09171234567', Customer::normalizePhone('+63 917 123 4567'));
        $this->assertSame('09171234567', Customer::normalizePhone('0917-123-4567'));
        $this->assertSame('09171234567', Customer::normalizePhone('9171234567'));
    }
}
