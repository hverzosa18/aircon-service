<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceType extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_diagnostic' => 'boolean', 'is_cleaning' => 'boolean', 'is_active' => 'boolean'];
    }

    public function basePrices(): HasMany
    {
        return $this->hasMany(BasePrice::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort');
    }
}
