<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOrderExtra extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'approved' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (JobOrderExtra $extra) {
            $extra->amount = round((float) $extra->quantity * (float) $extra->unit_price, 2);
        });

        static::saved(fn (JobOrderExtra $extra) => $extra->jobOrder->refreshExtraTotal());
        static::deleted(fn (JobOrderExtra $extra) => $extra->jobOrder->refreshExtraTotal());
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }
}
