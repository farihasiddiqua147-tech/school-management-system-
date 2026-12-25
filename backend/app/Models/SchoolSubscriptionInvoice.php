<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolSubscriptionInvoice extends Model
{
    protected $fillable = [
        'invoice_number','school_id','subscription_id','plan_id','amount','currency',
        'discount_amount','vat_amount','coupon_code','status','due_at','paid_at','created_by','metadata',
    ];

    protected function casts(): array
    {
        return ['amount'=>'decimal:2','discount_amount'=>'decimal:2','vat_amount'=>'decimal:2','due_at'=>'datetime','paid_at'=>'datetime','metadata'=>'array'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function subscription(): BelongsTo { return $this->belongsTo(Subscription::class); }
    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function paymentRequests(): HasMany { return $this->hasMany(SubscriptionPaymentRequest::class, 'invoice_id'); }
}
