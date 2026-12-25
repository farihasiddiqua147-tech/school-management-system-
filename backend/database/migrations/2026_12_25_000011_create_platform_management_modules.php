<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->string('banner_path')->nullable();
            $table->string('primary_color', 7)->default('#3659d9');
            $table->string('tagline', 160)->nullable();
            $table->string('footer_text', 300)->nullable();
        });

        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->foreignId('coupon_id')->nullable()->after('plan_id')->constrained('platform_coupons')->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->decimal('discount_amount', 12, 2)->default(0);
        });

        Schema::create('platform_coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description', 500)->nullable();
            $table->enum('discount_type', ['percent', 'fixed']);
            $table->decimal('discount_value', 12, 2);
            $table->char('currency', 3)->default('BDT');
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redemption_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('school_support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('ticket_number')->unique();
            $table->string('subject', 180);
            $table->text('description');
            $table->string('category', 40)->default('general');
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('open');
            $table->string('assigned_to', 120)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority', 'updated_at']);
            $table->index(['school_id', 'created_at']);
        });

        Schema::create('school_support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('school_support_tickets')->cascadeOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_role', 32);
            $table->text('message');
            $table->boolean('is_internal_note')->default(false);
            $table->timestamps();
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('platform_security_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alert_type', 80);
            $table->string('severity', 16)->default('medium');
            $table->string('summary', 240);
            $table->json('details')->nullable();
            $table->string('status', 24)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['severity', 'status', 'created_at']);
        });

        Schema::create('school_identity_verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('identity_type', 40);
            $table->string('reference_code', 160)->nullable();
            $table->string('status', 24)->default('pending');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_identity_verification_requests');
        Schema::dropIfExists('platform_security_alerts');
        Schema::dropIfExists('school_support_ticket_messages');
        Schema::dropIfExists('school_support_tickets');
        Schema::dropIfExists('platform_coupons');
        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['coupon_code', 'discount_amount']);
        });
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['banner_path', 'primary_color', 'tagline', 'footer_text']);
        });
    }
};
