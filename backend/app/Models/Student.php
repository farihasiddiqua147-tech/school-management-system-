<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Student extends Model
{
    protected $fillable = ['school_id', 'admission_number', 'name', 'class_name', 'section', 'roll_number', 'date_of_birth', 'guardian_name', 'guardian_phone', 'status'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function guardians(): BelongsToMany { return $this->belongsToMany(User::class, 'guardian_student', 'student_id', 'guardian_id')->withTimestamps(); }
}
