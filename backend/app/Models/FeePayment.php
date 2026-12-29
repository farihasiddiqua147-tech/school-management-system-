<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeePayment extends Model
{
    protected $fillable = ['school_id', 'invoice_id', 'student_id', 'received_by', 'source_record_id', 'amount', 'method', 'transaction_reference', 'paid_at'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'paid_at' => 'datetime']; }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(FeeInvoice::class, 'invoice_id'); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
}
