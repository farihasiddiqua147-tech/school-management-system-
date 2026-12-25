<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('isbn', 40)->nullable();
            $table->string('title', 200);
            $table->string('author', 160)->nullable();
            $table->string('category', 100)->nullable();
            $table->unsignedInteger('copies_total')->default(1);
            $table->unsignedInteger('copies_available')->default(1);
            $table->timestamps();
            $table->unique(['school_id', 'isbn']);
            $table->index(['school_id', 'title']);
        });

        Schema::create('library_loans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('issued_on');
            $table->date('due_on');
            $table->date('returned_on')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'returned_on']);
            $table->index(['school_id', 'due_on', 'returned_on']);
        });

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('item_name', 200);
            $table->string('category', 100)->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->string('unit', 40)->default('piece');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'item_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('library_loans');
        Schema::dropIfExists('library_books');
    }
};
