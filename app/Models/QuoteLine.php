<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteLine extends Model
{
    public const TYPES = ['service' => 'Service', 'add_on' => 'Add-on', 'travel' => 'Travel fee', 'discount' => 'Discount'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saving(function (QuoteLine $line) {
            $amount = round((float) $line->quantity * (float) $line->unit_price, 2);
            $line->amount = $line->type === 'discount' ? -abs($amount) : $amount;
        });
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }
}
