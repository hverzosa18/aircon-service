<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['reminders_opt_out' => 'boolean', 'reminder_interval_months' => 'integer'];
    }

    protected static function booted(): void
    {
        // Opting out (from the portal or the admin) stops reminders already scheduled.
        static::saved(function (Customer $customer) {
            if ($customer->wasChanged('reminders_opt_out') && $customer->reminders_opt_out) {
                $customer->reminders()->whereIn('status', ['pending', 'sent'])->update(['status' => 'cancelled']);
            }
        });
    }

    public function travelZone(): BelongsTo
    {
        return $this->belongsTo(TravelZone::class);
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function jobOrders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    public function isRepeat(): bool
    {
        return $this->jobOrders()->where('status', 'completed')->exists();
    }

    /** Normalise PH mobile numbers to 09XXXXXXXXX so repeat customers are matched. */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        if (str_starts_with($digits, '63') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            return '0'.$digits;
        }

        return $digits;
    }
}
