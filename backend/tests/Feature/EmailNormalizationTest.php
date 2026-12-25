<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_accepts_email_with_different_case_and_surrounding_spaces(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Email Login School', 'slug' => 'email-login-school',
            'email' => 'school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        User::create([
            'school_id' => $school->id, 'name' => 'School Owner',
            'email' => 'owner.email@example.test', 'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => '  OWNER.EMAIL@EXAMPLE.TEST ',
            'password' => 'StrongPassword123!',
        ])->assertOk()
          ->assertJsonPath('user.email', 'owner.email@example.test')
          ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    }
}
