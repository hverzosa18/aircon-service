<?php

namespace Database\Seeders;

use App\Models\AddOn;
use App\Models\BasePrice;
use App\Models\Discount;
use App\Models\ServiceType;
use App\Models\Technician;
use App\Models\TravelZone;
use App\Models\UnitType;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo logins with the password "password" are for local testing only.
        // In production, create the real admin with: php artisan app:create-admin
        $demoLogins = ! app()->isProduction();

        if ($demoLogins) {
            User::firstOrCreate(
                ['email' => 'admin@example.com'],
                ['name' => 'Admin', 'password' => 'password'],
            );
        }

        $services = collect([
            ['name' => 'General cleaning', 'slug' => 'cleaning', 'is_cleaning' => true, 'description' => 'Filter, coil and drain cleaning with test run.'],
            ['name' => 'Chemical cleaning', 'slug' => 'chemical-cleaning', 'is_cleaning' => true, 'description' => 'Deep coil wash for units that cool poorly or smell.'],
            ['name' => 'Installation', 'slug' => 'installation', 'description' => 'Standard installation, up to 10 ft of pipe.'],
            ['name' => 'Repair', 'slug' => 'repair', 'is_diagnostic' => true, 'description' => 'Diagnostic visit. Parts and labor are quoted on site before any work.'],
            ['name' => 'Freon recharge', 'slug' => 'freon-recharge', 'description' => 'Leak check and refrigerant top-up.'],
            ['name' => 'Dismantle', 'slug' => 'dismantle', 'description' => 'Remove unit and recover refrigerant.'],
        ])->mapWithKeys(fn ($s, $i) => [$s['slug'] => ServiceType::updateOrCreate(['slug' => $s['slug']], $s + ['sort' => $i])]);

        $units = collect([
            ['name' => 'Window type', 'slug' => 'window'],
            ['name' => 'Split type', 'slug' => 'split'],
            ['name' => 'Floor-mounted', 'slug' => 'floor-mounted'],
            ['name' => 'Ceiling cassette', 'slug' => 'cassette'],
        ])->mapWithKeys(fn ($u, $i) => [$u['slug'] => UnitType::updateOrCreate(['slug' => $u['slug']], $u + ['sort' => $i])]);

        // Base prices in PHP: [service][unit] => [hp => amount]
        $hp = [0.5, 0.75, 1, 1.5, 2, 2.5, 3];
        $big = [2, 2.5, 3, 4, 5];
        $table = [
            'cleaning' => ['window' => [$hp, 800, 100], 'split' => [$hp, 1200, 150], 'floor-mounted' => [$big, 2500, 300], 'cassette' => [$big, 3000, 300]],
            'chemical-cleaning' => ['window' => [$hp, 1800, 150], 'split' => [$hp, 2800, 250], 'floor-mounted' => [$big, 4500, 400], 'cassette' => [$big, 5000, 400]],
            'installation' => ['window' => [$hp, 1500, 200], 'split' => [$hp, 5000, 500], 'floor-mounted' => [$big, 9000, 1000], 'cassette' => [$big, 11000, 1000]],
            'repair' => ['window' => [$hp, 500, 0], 'split' => [$hp, 700, 0], 'floor-mounted' => [$big, 1000, 0], 'cassette' => [$big, 1000, 0]],
            'freon-recharge' => ['window' => [$hp, 1500, 200], 'split' => [$hp, 2500, 300], 'floor-mounted' => [$big, 4000, 500], 'cassette' => [$big, 4500, 500]],
            'dismantle' => ['window' => [$hp, 500, 50], 'split' => [$hp, 1500, 150], 'floor-mounted' => [$big, 2500, 250], 'cassette' => [$big, 3000, 250]],
        ];

        foreach ($table as $service => $byUnit) {
            foreach ($byUnit as $unit => [$sizes, $start, $step]) {
                foreach ($sizes as $i => $size) {
                    BasePrice::updateOrCreate(
                        ['service_type_id' => $services[$service]->id, 'unit_type_id' => $units[$unit]->id, 'horsepower' => $size],
                        ['amount' => $start + $step * $i],
                    );
                }
            }
        }

        foreach ([
            ['name' => 'Extra copper pipe', 'unit_label' => 'per ft', 'unit_price' => 350],
            ['name' => 'Outdoor unit bracket', 'unit_label' => 'set', 'unit_price' => 1200],
            ['name' => 'Wall drilling (concrete)', 'unit_label' => 'per hole', 'unit_price' => 500],
            ['name' => 'Electrical wiring', 'unit_label' => 'per meter', 'unit_price' => 80],
            ['name' => 'Drain hose extension', 'unit_label' => 'per meter', 'unit_price' => 60],
        ] as $addOn) {
            AddOn::updateOrCreate(['name' => $addOn['name']], $addOn);
        }

        foreach ([
            ['name' => 'Zone A - Nearby', 'areas' => 'Within 5 km of the shop', 'fee' => 0],
            ['name' => 'Zone B - City', 'areas' => '5 to 15 km', 'fee' => 200],
            ['name' => 'Zone C - Outskirts', 'areas' => '15 to 30 km', 'fee' => 450],
        ] as $i => $zone) {
            TravelZone::updateOrCreate(['name' => $zone['name']], $zone + ['sort' => $i]);
        }

        foreach ([
            ['name' => 'Multi-unit 3+', 'kind' => 'multi_unit', 'value_type' => 'percent', 'value' => 10, 'min_units' => 3],
            ['name' => 'Multi-unit 5+', 'kind' => 'multi_unit', 'value_type' => 'percent', 'value' => 15, 'min_units' => 5],
            ['name' => 'Repeat customer', 'kind' => 'repeat_customer', 'value_type' => 'percent', 'value' => 5],
            ['name' => 'Summer promo', 'kind' => 'promo', 'code' => 'COOL100', 'value_type' => 'fixed', 'value' => 100],
        ] as $discount) {
            Discount::updateOrCreate(['name' => $discount['name']], $discount);
        }

        // Sample technicians with local test logins for the technician app (/tech).
        if (! $demoLogins) {
            return;
        }

        foreach (['Juan Dela Cruz' => 'juan', 'Mark Santos' => 'mark', 'Rico Reyes' => 'rico'] as $name => $handle) {
            $user = User::firstOrCreate(
                ['email' => "{$handle}@example.com"],
                ['name' => $name, 'password' => 'password', 'role' => 'technician'],
            );
            Technician::updateOrCreate(['name' => $name], ['user_id' => $user->id]);
        }
    }
}
