<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->string('bkash_merchant_number', 32)->nullable();
            $table->text('bank_payment_instructions')->nullable();
        });
        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->decimal('vat_amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payment_requests', function (Blueprint $table): void {
            $table->dropColumn('vat_amount');
        });
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['vat_rate', 'bkash_merchant_number', 'bank_payment_instructions']);
        });
    }
};
