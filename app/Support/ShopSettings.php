<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Shop details and booking rules edited in Admin > Settings. Saved values
 * override config/business.php (and its .env defaults) on every request.
 */
class ShopSettings
{
    /** Setting key => cast. Keys match config('business.*'). */
    public const KEYS = [
        'name' => 'string',
        'phone' => 'string',
        'messenger_url' => 'string',
        'service_area' => 'string',
        'hours' => 'string',
        'jobs_per_slot' => 'int_or_null',
        'closed_days' => 'int_array',
        'booking_lead_days' => 'int',
        'change_cutoff_hours' => 'int',
        'cleaning_reminder_months' => 'int',
        'deposit_percent' => 'float',
    ];

    private const CACHE_KEY = 'shop-settings';

    /** Copy saved settings into config. Safe to call before the settings table exists. */
    public static function apply(): void
    {
        try {
            $saved = Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return DB::table('settings')->pluck('value', 'key')
                    ->map(fn ($json) => json_decode($json, true))
                    ->all();
            });
        } catch (Throwable) {
            return; // No database yet (fresh install, artisan package:discover, ...).
        }

        foreach ($saved as $key => $value) {
            if (array_key_exists($key, self::KEYS)) {
                config(["business.{$key}" => self::cast($key, $value)]);
            }
        }
    }

    public static function current(): array
    {
        return collect(self::KEYS)->mapWithKeys(fn ($cast, $key) => [$key => config("business.{$key}")])->all();
    }

    public static function save(array $values): void
    {
        $now = now();
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            $value = self::cast($key, $value);
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => $now, 'created_at' => $now]);
            config(["business.{$key}" => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    private static function cast(string $key, mixed $value): mixed
    {
        return match (self::KEYS[$key]) {
            'int' => (int) $value,
            'float' => (float) $value,
            'int_or_null' => $value === null || $value === '' ? null : (int) $value,
            'int_array' => array_values(array_map('intval', (array) $value)),
            default => trim((string) $value),
        };
    }
}
