<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamRecord extends Model
{
    protected $fillable = [
        'school_id', 'created_by', 'source_record_id', 'title', 'subject', 'exam_date', 'total_marks',
    ];

    protected function casts(): array
    {
        return ['exam_date' => 'date', 'total_marks' => 'decimal:2'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SchoolRecord::class, 'source_record_id');
    }
}
