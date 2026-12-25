<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Plan extends Model {
 protected $fillable=['name','code','monthly_price','currency','student_limit','features','is_active'];
 protected function casts(): array { return ['monthly_price'=>'decimal:2','features'=>'array','is_active'=>'boolean']; }
 public function subscriptions(): HasMany { return $this->hasMany(Subscription::class); }
}
