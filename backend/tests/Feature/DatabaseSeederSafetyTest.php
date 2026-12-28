<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseeding_does_not_overwrite_super_admin_plan_customizations(): void
    {
        $basic = Plan::create([
            'name' => 'Basic Custom',
            'code' => 'basic',
            'monthly_price' => 777,
            'currency' => 'BDT',
            'student_limit' => 450,
            'features' => ['students', 'reports'],
            'is_active' => false,
        ]);

        $this->seed(DatabaseSeeder::class);

        $basic->refresh();
        $this->assertSame('Basic Custom', $basic->name);
        $this->assertSame('777.00', $basic->monthly_price);
        $this->assertSame(450, $basic->student_limit);
        $this->assertSame(['students', 'reports'], $basic->features);
        $this->assertFalse($basic->is_active);
        $this->assertDatabaseHas('plans', ['code' => 'standard']);
        $this->assertDatabaseHas('plans', ['code' => 'premium']);
    }

    public function test_reseeding_does_not_reenable_an_existing_disabled_super_admin(): void
    {
        $email = 'seed-safety-admin@example.test';
        $originalEmail = getenv('SUPER_ADMIN_EMAIL');
        $originalPassword = getenv('SUPER_ADMIN_PASSWORD');
        $originalName = getenv('SUPER_ADMIN_NAME');

        try {
            putenv('SUPER_ADMIN_EMAIL='.$email);
            putenv('SUPER_ADMIN_PASSWORD=BootstrapOnlyPassword123!');
            putenv('SUPER_ADMIN_NAME=Bootstrap Admin');
            $_ENV['SUPER_ADMIN_EMAIL'] = $email;
            $_ENV['SUPER_ADMIN_PASSWORD'] = 'BootstrapOnlyPassword123!';
            $_ENV['SUPER_ADMIN_NAME'] = 'Bootstrap Admin';

            $admin = User::create([
                'school_id' => null,
                'name' => 'Existing Admin',
                'email' => $email,
                'password' => 'ExistingPassword123!',
                'role' => 'super_admin',
                'is_active' => false,
            ]);

            $this->seed(DatabaseSeeder::class);

            $admin->refresh();
            $this->assertFalse($admin->is_active);
            $this->assertSame('Existing Admin', $admin->name);
            $this->assertTrue(password_verify('ExistingPassword123!', $admin->password));
            $this->assertFalse(password_verify('BootstrapOnlyPassword123!', $admin->password));
        } finally {
            foreach (['SUPER_ADMIN_EMAIL' => $originalEmail, 'SUPER_ADMIN_PASSWORD' => $originalPassword, 'SUPER_ADMIN_NAME' => $originalName] as $key => $value) {
                if ($value === false) {
                    putenv($key);
                    unset($_ENV[$key]);
                } else {
                    putenv($key.'='.$value);
                    $_ENV[$key] = $value;
                }
            }
        }
    }
}
