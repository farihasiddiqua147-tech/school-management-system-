<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformCoupon extends Model
{
    protected $fillable = ['code','description','discount_type','discount_value','currency','max_redemptions','redemption_count','starts_at','ends_at','is_active','created_by'];
    protected function casts(): array { return ['discount_value'=>'decimal:2','max_redemptions'=>'integer','redemption_count'=>'integer','starts_at'=>'datetime','ends_at'=>'datetime','is_active'=>'boolean']; }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function isRedeemable(string $currency): bool
    {
        return $this->is_active
            && strtoupper($this->currency) === strtoupper($currency)
            && (!$this->starts_at || $this->starts_at->isPast())
            && (!$this->ends_at || $this->ends_at->isFuture())
            && ($this->max_redemptions === null || $this->redemption_count < $this->max_redemptions);
    }
    public function discountFor(float $amount): float
    {
        $discount = $this->discount_type === 'percent' ? $amount * ((float) $this->discount_value / 100) : (float) $this->discount_value;
        return round(min($amount, max(0, $discount)), 2);
    }
}
