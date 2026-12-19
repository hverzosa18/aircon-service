<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Discount extends Model
{
    public const KINDS = [
        'multi_unit' => 'Multi-unit',
        'promo' => 'Promo code',
        'repeat_customer' => 'Repeat customer',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function scopeCurrent(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public function amountFor(float $subtotal): float
    {
        $amount = $this->value_type === 'percent'
            ? $subtotal * ((float) $this->value / 100)
            : (float) $this->value;

        return round(min($amount, $subtotal), 2);
    }

    public function label(): string
    {
        return $this->value_type === 'percent'
            ? sprintf('%s (%s%%)', $this->name, rtrim(rtrim((string) $this->value, '0'), '.'))
            : $this->name;
    }
}
