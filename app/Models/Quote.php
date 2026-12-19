<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Quote extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'declined' => 'Declined'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'travel_fee' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'total' => 'decimal:2',
            'has_diagnostic' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Quote $quote) {
            $quote->token ??= Str::random(32);
            $quote->number ??= 'Q-'.now()->format('ym').'-'.str_pad((string) (static::max('id') + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    public function publicUrl(): string
    {
        return route('quote.show', $this->token);
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function travelZone(): BelongsTo
    {
        return $this->belongsTo(TravelZone::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('sort');
    }

    public function jobOrder(): HasOne
    {
        return $this->hasOne(JobOrder::class);
    }

    /** Recompute snapshot totals from the saved lines. */
    public function refreshTotals(): void
    {
        $lines = $this->lines()->get();

        $this->subtotal = $lines->whereIn('type', ['service', 'add_on'])->sum('amount');
        $this->travel_fee = $lines->where('type', 'travel')->sum('amount');
        $this->discount_total = abs($lines->where('type', 'discount')->sum('amount'));
        $this->total = max(0, $this->subtotal + $this->travel_fee - $this->discount_total);
        $this->save();
    }
}
