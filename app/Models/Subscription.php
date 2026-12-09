<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class Subscription extends Model
{
    protected $fillable = [
        'business_id',
        'plan_id',
        'current_period_start',
        'current_period_end',
        'usage_reset_at',
        'starts_at',
        'ends_at',
        'status',
        'payment_status',
    ];

    protected $casts = [
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'usage_reset_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function countFrom(): Carbon
    {
        return $this->usage_reset_at->gt($this->current_period_start) ? $this->usage_reset_at : $this->current_period_start;
    }

    public function daysRemaining(): int
    {
        return (int) now()->diffInDays($this->current_period_end, false);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeDueForExpiration($query)
    {
        return $query->where('status', 'active')->where('current_period_end', '<=', now());
    }
}