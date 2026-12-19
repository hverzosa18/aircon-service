<?php

namespace App\Services;

class PricingResult
{
    /** @var array<int, array{type:string, description:string, quantity:float, unit_price:float, amount:float}> */
    public array $lines = [];

    /** @var array<int, string> Items with no row in the price table. */
    public array $unpriced = [];

    public bool $hasDiagnostic = false;

    public bool $promoInvalid = false;

    public function addLine(string $type, string $description, float $quantity, float $unitPrice, ?int $serviceTypeId = null): void
    {
        $amount = round($quantity * $unitPrice, 2);

        $this->lines[] = [
            'service_type_id' => $serviceTypeId,
            'type' => $type,
            'description' => $description,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'amount' => $type === 'discount' ? -$amount : $amount,
        ];
    }

    public function subtotal(): float
    {
        return $this->sum(['service', 'add_on']);
    }

    public function travelFee(): float
    {
        return $this->sum(['travel']);
    }

    public function discountTotal(): float
    {
        return abs($this->sum(['discount']));
    }

    public function total(): float
    {
        return max(0, round($this->subtotal() + $this->travelFee() - $this->discountTotal(), 2));
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    private function sum(array $types): float
    {
        return round(collect($this->lines)->whereIn('type', $types)->sum('amount'), 2);
    }
}
