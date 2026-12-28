<?php

namespace App\\Providers;

use App\\Models\\PlatformSetting;
use Illuminate\\Support\\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        try {
            $settings = PlatformSetting::query()->first();
            $email = $settings?->email_settings ?? [];
            if (!empty($email['from_name'])) {
                config(['mail.from.name' => $email['from_name']]);
            }
            if (!empty($email['from_address'])) {
                config(['mail.from.address' => $email['from_address']]);
            }
        } catch (Throwable) {
            // The application must still boot during first install and migrations.
        }
    }
}
