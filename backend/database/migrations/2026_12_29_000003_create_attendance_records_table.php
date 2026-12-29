<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->constrained('school_records')->nullOnDelete();
            $table->date('attendance_date');
            $table->string('status', 16);
            $table->string('title', 180)->default('Attendance');
            $table->timestamps();

            $table->unique(['school_id', 'student_id', 'attendance_date'], 'attendance_records_school_student_date_unique');
            $table->unique('source_record_id', 'attendance_records_source_record_unique');
            $table->index(['school_id', 'attendance_date']);
            $table->index(['school_id', 'student_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
