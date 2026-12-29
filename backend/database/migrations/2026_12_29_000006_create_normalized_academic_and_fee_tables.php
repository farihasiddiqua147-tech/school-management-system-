<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->unique()->constrained('school_records')->nullOnDelete();
            $table->string('name', 100);
            $table->string('section', 40)->nullable();
            $table->string('room', 80)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'name', 'section']);
            $table->index(['school_id', 'name']);
        });

        Schema::create('class_routines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->unique()->constrained('school_records')->nullOnDelete();
            $table->string('subject', 120);
            $table->string('weekday', 16);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room', 80)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'class_id', 'weekday']);
        });

        Schema::create('homework_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->unique()->constrained('school_records')->nullOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'class_id', 'due_date']);
            $table->index(['school_id', 'student_id', 'due_date']);
        });

        Schema::create('fee_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_record_id')->nullable()->unique()->constrained('school_records')->nullOnDelete();
            $table->string('title', 180);
            $table->decimal('amount', 12, 2);
            $table->date('due_date')->nullable();
            $table->string('status', 24)->default('unpaid');
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'status']);
        });

        Schema::create('fee_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('fee_invoices')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_record_id')->nullable()->unique()->constrained('school_records')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 40)->nullable();
            $table->string('transaction_reference', 160)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'paid_at']);
            $table->index(['school_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('fee_invoices');
        Schema::dropIfExists('homework_assignments');
        Schema::dropIfExists('class_routines');
        Schema::dropIfExists('school_classes');
    }
};
