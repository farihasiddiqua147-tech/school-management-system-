<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SchoolModulePlanAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_and_inventory_are_blocked_when_not_in_the_school_plan(): void
    {
        $plan = Plan::create([
            'name' => 'Starter', 'code' => 'starter-modules', 'monthly_price' => 299,
            'currency' => 'BDT', 'student_limit' => 100,
            'features' => ['students', 'attendance', 'classes'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Starter School', 'slug' => 'starter-school-modules',
            'email' => 'starter-modules@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Starter Admin',
            'email' => 'starter-admin-modules@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/library/books')
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'The library module is not included in the current subscription plan.']);

        $this->getJson('/api/inventory')
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'The inventory module is not included in the current subscription plan.']);
    }
}
