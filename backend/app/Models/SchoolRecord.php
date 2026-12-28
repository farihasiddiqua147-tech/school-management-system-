<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolRecord extends Model
{
    protected $fillable = ['school_id', 'created_by', 'module', 'title', 'payload', 'record_date', 'amount', 'status'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'record_date' => 'date:Y-m-d', 'amount' => 'decimal:2'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
