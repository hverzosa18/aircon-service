<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TravelZone extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['fee' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort');
    }
}
