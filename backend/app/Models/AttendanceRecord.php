<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    protected $fillable = [
        'school_id',
        'student_id',
        'created_by',
        'source_record_id',
        'attendance_date',
        'status',
        'title',
    ];

    protected function casts(): array
    {
        return ['attendance_date' => 'date'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SchoolRecord::class, 'source_record_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
