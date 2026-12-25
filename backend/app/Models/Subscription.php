<?php
namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class Subscription extends Model
{
    protected $fillable = ['school_id', 'plan_id', 'status', 'trial_ends_at', 'starts_at', 'ends_at', 'approved_at'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }

    public function isAccessible(): bool
    {
        if ($this->status === 'active') {
            return $this->ends_at === null || $this->ends_at->isFuture();
        }

        return $this->status === 'trial' && $this->trial_ends_at?->isFuture() === true;
    }
}
