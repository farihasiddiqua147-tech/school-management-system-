<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499, 'currency' => 'BDT', 'student_limit' => 300, 'features' => ['students', 'attendance', 'classes', 'notices']],
            ['name' => 'Standard', 'code' => 'standard', 'monthly_price' => 999, 'currency' => 'BDT', 'student_limit' => 1000, 'features' => ['students', 'attendance', 'classes', 'exams', 'results', 'fees', 'notices']],
            ['name' => 'Premium', 'code' => 'premium', 'monthly_price' => 1999, 'currency' => 'BDT', 'student_limit' => null, 'features' => ['all_modules', 'reports', 'accounts', 'branding', 'priority_support']],
        ] as $plan) {
            // Seed defaults only when a plan is first created. Updating defaults
            // on every container restart would overwrite prices/features edited
            // by the Super Admin in production.
            Plan::firstOrCreate(
                ['code' => $plan['code']],
                [...$plan, 'is_active' => true],
            );
        }

        $adminEmail = strtolower(trim((string) env('SUPER_ADMIN_EMAIL', '')));
        $adminPassword = (string) env('SUPER_ADMIN_PASSWORD', '');

        if ($adminEmail !== '' && $adminPassword !== '') {
            // Bootstrap the initial platform administrator only once. A restart
            // must not silently reset a changed password or re-enable a disabled
            // administrator account. Rotate credentials through an explicit,
            // audited administrative process instead.
            User::firstOrCreate(
                ['email' => $adminEmail],
                [
                    'school_id' => null,
                    'name' => env('SUPER_ADMIN_NAME', 'Platform Super Admin'),
                    'password' => $adminPassword,
                    'role' => 'super_admin',
                    'is_active' => true,
                ],
            );
        }
    }
}
