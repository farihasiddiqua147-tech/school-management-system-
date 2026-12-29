<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->constrained('school_records')->nullOnDelete();
            $table->string('title', 180);
            $table->string('subject', 120);
            $table->date('exam_date')->nullable();
            $table->decimal('total_marks', 8, 2);
            $table->timestamps();

            $table->unique('source_record_id', 'exam_records_source_record_unique');
            $table->index(['school_id', 'exam_date']);
            $table->index(['school_id', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_records');
    }
};
