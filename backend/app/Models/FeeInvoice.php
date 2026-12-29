<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeInvoice extends Model
{
    protected $fillable = ['school_id', 'student_id', 'source_record_id', 'title', 'amount', 'due_date', 'status'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'due_date' => 'date']; }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function payments(): HasMany { return $this->hasMany(FeePayment::class, 'invoice_id'); }
}
