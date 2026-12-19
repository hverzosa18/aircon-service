<?php

namespace App\Services;

use App\Models\AddOn;
use App\Models\BasePrice;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\ServiceType;
use App\Models\TravelZone;
use App\Models\UnitType;

/**
 * Quote = base price (service x unit type x HP) + add-ons + travel fee - discounts.
 *
 * Repair services are priced at their diagnostic fee only: parts and labor are
 * added on site and approved by the customer before any repair work starts.
 */
class PricingEngine
{
    /**
     * @param  array<int, array{service_type_id:int|string|null, unit_type_id:int|string|null, horsepower:float|string|null, quantity?:int|string|null}>  $items
     * @param  array<int, array{add_on_id:int|string, quantity:float|int|string}>  $addOns
     */
    public function estimate(
        array $items,
        int|string|null $travelZoneId = null,
        ?string $promoCode = null,
        ?Customer $customer = null,
        array $addOns = [],
    ): PricingResult {
        $result = new PricingResult;
        $units = 0;

        foreach ($items as $item) {
            if (empty($item['service_type_id']) || empty($item['unit_type_id']) || empty($item['horsepower'])) {
                continue;
            }

            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $service = ServiceType::find($item['service_type_id']);
            $unit = UnitType::find($item['unit_type_id']);

            if (! $service || ! $unit) {
                continue;
            }

            $price = $this->basePrice($service->id, $unit->id, (float) $item['horsepower']);

            if ($price === null) {
                $result->unpriced[] = sprintf('%s - %s %sHP', $service->name, $unit->name, $this->hp($item['horsepower']));

                continue;
            }

            $units += $qty;
            $result->hasDiagnostic = $result->hasDiagnostic || $service->is_diagnostic;
            $result->addLine(
                'service',
                sprintf('%s%s - %s %sHP', $service->name, $service->is_diagnostic ? ' (diagnostic fee)' : '', $unit->name, $this->hp($item['horsepower'])),
                $qty,
                $price,
                $service->id,
            );
        }

        foreach ($addOns as $addOn) {
            $model = AddOn::find($addOn['add_on_id'] ?? null);
            $qty = (float) ($addOn['quantity'] ?? 0);

            if ($model && $qty > 0) {
                $result->addLine('add_on', "{$model->name} ({$model->unit_label})", $qty, (float) $model->unit_price);
            }
        }

        if ($travelZoneId && $units > 0 && ($zone = TravelZone::find($travelZoneId)) && (float) $zone->fee > 0) {
            $result->addLine('travel', "Travel fee - {$zone->name}", 1, (float) $zone->fee);
        }

        if ($units > 0) {
            $this->applyDiscounts($result, $units, $promoCode, $customer);
        }

        return $result;
    }

    public function basePrice(int $serviceTypeId, int $unitTypeId, float $horsepower): ?float
    {
        $query = BasePrice::where('service_type_id', $serviceTypeId)->where('unit_type_id', $unitTypeId);

        // Exact HP, else the next bigger size in the table.
        $row = (clone $query)->where('horsepower', '>=', $horsepower - 0.001)->orderBy('horsepower')->first();

        return $row ? (float) $row->amount : null;
    }

    private function applyDiscounts(PricingResult $result, int $units, ?string $promoCode, ?Customer $customer): void
    {
        $base = $result->subtotal();
        $discounts = collect();

        $multiUnit = Discount::current()->where('kind', 'multi_unit')
            ->where('min_units', '<=', $units)
            ->get()
            ->sortByDesc(fn (Discount $d) => $d->amountFor($base))
            ->first();
        $discounts->push($multiUnit);

        if ($promoCode = trim((string) $promoCode)) {
            $promo = Discount::current()->where('kind', 'promo')->whereRaw('upper(code) = ?', [strtoupper($promoCode)])->first();
            $promo ? $discounts->push($promo) : $result->promoInvalid = true;
        }

        if ($customer?->exists && $customer->isRepeat()) {
            $discounts->push(Discount::current()->where('kind', 'repeat_customer')->first());
        }

        $remaining = $base;
        foreach ($discounts->filter() as $discount) {
            $amount = min($discount->amountFor($base), $remaining);
            if ($amount <= 0) {
                continue;
            }
            $remaining -= $amount;
            $result->addLine('discount', $discount->label(), 1, $amount);
        }
    }

    private function hp(float|string $hp): string
    {
        return rtrim(rtrim(number_format((float) $hp, 2), '0'), '.');
    }
}
