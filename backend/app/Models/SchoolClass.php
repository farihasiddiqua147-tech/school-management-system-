<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolClass extends Model
{
    protected $table = 'school_classes';
    protected $fillable = ['school_id', 'class_teacher_id', 'source_record_id', 'name', 'section', 'room'];

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'class_teacher_id'); }
    public function routines(): HasMany { return $this->hasMany(ClassRoutine::class, 'class_id'); }
    public function homework(): HasMany { return $this->hasMany(HomeworkAssignment::class, 'class_id'); }
}
