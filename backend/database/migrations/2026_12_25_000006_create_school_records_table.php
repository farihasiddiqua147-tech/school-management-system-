<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 32);
            $table->string('title', 180);
            $table->json('payload')->nullable();
            $table->date('record_date')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->index(['school_id', 'module', 'record_date']);
            $table->index(['school_id', 'module', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_records');
    }
};
