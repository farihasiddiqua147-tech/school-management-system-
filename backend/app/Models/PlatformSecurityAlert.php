<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformSecurityAlert extends Model
{
    protected $fillable = ['school_id','alert_type','severity','summary','details','status','resolved_by','resolved_at'];
    protected function casts(): array { return ['details'=>'array','resolved_at'=>'datetime']; }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function resolver(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }
}
