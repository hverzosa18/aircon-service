<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SmsMessage extends Model
{
    protected $guarded = [];

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
