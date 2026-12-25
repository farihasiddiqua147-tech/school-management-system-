<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 64)->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->string('coupon_code', 40)->nullable();
            $table->string('status', 24)->default('issued');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'due_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->foreignId('invoice_id')->nullable()->constrained('school_subscription_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('invoice_id');
        });
        Schema::dropIfExists('school_subscription_invoices');
    }
};
