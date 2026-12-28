<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->string('app_icon_path')->nullable();
            $table->json('email_settings')->nullable();
            $table->json('notification_settings')->nullable();
            $table->json('public_site_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['app_icon_path', 'email_settings', 'notification_settings', 'public_site_settings']);
        });
    }
};
