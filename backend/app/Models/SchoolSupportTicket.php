<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolSupportTicket extends Model
{
    protected $fillable = ['school_id','created_by','ticket_number','subject','description','category','priority','status','assigned_to','resolved_at'];
    protected function casts(): array { return ['resolved_at'=>'datetime']; }
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function messages(): HasMany { return $this->hasMany(SchoolSupportTicketMessage::class, 'ticket_id'); }
}
