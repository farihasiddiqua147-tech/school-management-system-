<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Student extends Model {
 protected $fillable=['school_id','admission_number','name','class_name','section','roll_number','date_of_birth','guardian_name','guardian_phone','status'];
 protected function casts(): array { return ['date_of_birth'=>'date']; }
 public function school(): BelongsTo { return $this->belongsTo(School::class); }
}
