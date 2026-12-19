<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Inquiry extends Model
{
    public const STATUSES = ['new' => 'New', 'quoted' => 'Quoted', 'booked' => 'Booked', 'closed' => 'Closed'];

    public const CHANNELS = ['web' => 'Web form', 'messenger' => 'Messenger', 'phone' => 'Phone', 'walk_in' => 'Walk-in'];

    public const SLOTS = ['morning' => 'Morning (8am-12nn)', 'afternoon' => 'Afternoon (1pm-5pm)'];

    public const SLOT_STARTS = ['morning' => '08:00', 'afternoon' => '13:00'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['photos' => 'array', 'preferred_date' => 'date', 'estimate_total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry) {
            $inquiry->reference ??= 'INQ-'.now()->format('ymd').'-'.Str::upper(Str::random(4));
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function travelZone(): BelongsTo
    {
        return $this->belongsTo(TravelZone::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InquiryItem::class);
    }

    public function quote(): HasOne
    {
        return $this->hasOne(Quote::class)->latestOfMany();
    }
}
