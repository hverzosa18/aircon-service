<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Payment extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'paid' => 'Paid', 'refunded' => 'Refunded', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];

    public const METHODS = ['gcash' => 'GCash', 'paymaya' => 'Maya', 'grab_pay' => 'GrabPay', 'card' => 'Card'];

    protected $guarded = [];

    public function methodLabel(): ?string
    {
        return $this->method ? (self::METHODS[$this->method] ?? ucfirst(str_replace('_', ' ', $this->method))) : null;
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            $payment->token ??= Str::random(32);
        });
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }
}
