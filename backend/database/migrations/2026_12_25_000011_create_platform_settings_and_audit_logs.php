<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary()->default(1);
            $table->string('product_name', 80)->default('School SaaS');
            $table->string('company_name', 120)->default('SF-Core');
            $table->string('support_email', 254)->nullable();
            $table->string('whatsapp_support_phone', 32)->nullable();
            $table->string('default_locale', 5)->default('en');
            $table->char('default_currency', 3)->default('BDT');
            $table->string('logo_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->boolean('maintenance_mode')->default(false);
            $table->json('payment_methods')->nullable();
            $table->json('country_pricing')->nullable();
            $table->timestamps();
        });
        DB::table('platform_settings')->insert([
            'id' => 1,
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'maintenance_mode' => false,
            'payment_methods' => json_encode(['bkash' => true, 'bank_transfer' => true, 'nagad' => false]),
            'country_pricing' => json_encode(['BD' => ['currency' => 'BDT', 'symbol' => '৳']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Schema::create('platform_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 80)->nullable();
            $table->string('target_id', 80)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('platform_settings');
    }
};
