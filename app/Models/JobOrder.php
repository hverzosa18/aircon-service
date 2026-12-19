<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class JobOrder extends Model
{
    public const STATUSES = [
        'scheduled' => 'Scheduled',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const PAYMENT_METHODS = ['cash' => 'Cash', 'gcash' => 'GCash', 'maya' => 'Maya'];

    public const DEFAULT_CHECKLIST = [
        'Check unit operation before work',
        'Photo of unit before work',
        'Clean filters and coils',
        'Check refrigerant pressure',
        'Test run after work',
        'Photo of unit after work',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'checklist' => 'array',
            'photos' => 'array',
            'started_at' => 'datetime',
            'extras_approved_at' => 'datetime',
            'quoted_total' => 'decimal:2',
            'extra_total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'confirmation_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (JobOrder $job) {
            $job->token ??= Str::random(32);
            $job->number ??= 'JO-'.now()->format('ym').'-'.str_pad((string) (static::max('id') + 1), 4, '0', STR_PAD_LEFT);
            $job->checklist ??= collect(self::DEFAULT_CHECKLIST)
                ->map(fn ($task) => ['task' => $task, 'done' => false])
                ->all();
        });
    }

    public function receiptUrl(): string
    {
        return route('receipt.show', $this->token);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function depositPaid(): float
    {
        return (float) $this->payments()->where('status', 'paid')->sum('amount');
    }

    /** What is still owed on site after any online deposit. */
    public function balanceDue(): float
    {
        return max(0, round($this->amountDue() - $this->depositPaid(), 2));
    }

    public function includesCleaning(): bool
    {
        return (bool) $this->quote?->lines()->whereHas('serviceType', fn ($q) => $q->where('is_cleaning', true))->exists();
    }

    public function pendingExtras(): HasMany
    {
        return $this->extras()->where('approved', false);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(JobOrderExtra::class);
    }

    public function refreshExtraTotal(): void
    {
        $this->extra_total = $this->extras()->where('approved', true)->sum('amount');
        $this->save();
    }

    public function amountDue(): float
    {
        return (float) $this->quoted_total + (float) $this->extra_total;
    }
}
