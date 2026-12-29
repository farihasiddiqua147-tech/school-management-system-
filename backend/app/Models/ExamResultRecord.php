<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResultRecord extends Model
{
    protected $fillable = [
        'school_id', 'student_id', 'exam_id', 'created_by', 'source_record_id',
        'subject', 'marks_obtained', 'total_marks', 'percentage', 'grade', 'gpa',
    ];

    protected function casts(): array
    {
        return [
            'marks_obtained' => 'decimal:2',
            'total_marks' => 'decimal:2',
            'percentage' => 'decimal:2',
            'gpa' => 'decimal:2',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(ExamRecord::class, 'exam_id');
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
