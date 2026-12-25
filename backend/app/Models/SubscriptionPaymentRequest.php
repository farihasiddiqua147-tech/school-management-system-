<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPaymentRequest extends Model
{
    protected $fillable = [
        'school_id', 'plan_id', 'coupon_id', 'invoice_id', 'coupon_code', 'discount_amount', 'vat_amount',
        'reviewed_by', 'method', 'transaction_reference', 'amount', 'currency', 'status',
        'note', 'review_note', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'vat_amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function coupon(): BelongsTo { return $this->belongsTo(PlatformCoupon::class, 'coupon_id'); }
    public function invoice(): BelongsTo { return $this->belongsTo(SchoolSubscriptionInvoice::class, 'invoice_id'); }
}
