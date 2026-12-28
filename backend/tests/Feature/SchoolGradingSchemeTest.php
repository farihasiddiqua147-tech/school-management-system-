<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SchoolGradingSchemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_grading_scheme_must_cover_zero_to_one_hundred_without_gaps(): void
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'grading-scheme-test', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Grading Scheme School', 'slug' => 'grading-scheme-school',
            'email' => 'grading-scheme@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'grading-scheme-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/school', [
            'grading_scheme' => [
                ['min' => 0, 'max' => 49.99, 'grade' => 'F', 'gpa' => 0],
                ['min' => 60, 'max' => 100, 'grade' => 'A', 'gpa' => 5],
            ],
        ])->assertUnprocessable()
            ->assertJsonFragment(['message' => 'The grading scheme must not leave gaps between grade bands.']);

        $this->patchJson('/api/school', [
            'grading_scheme' => [
                ['min' => 0, 'max' => 49.99, 'grade' => 'F', 'gpa' => 0],
                ['min' => 50, 'max' => 79.99, 'grade' => 'B', 'gpa' => 3],
                ['min' => 80, 'max' => 100, 'grade' => 'A', 'gpa' => 5],
            ],
        ])->assertOk()
            ->assertJsonPath('school.grading_scheme.0.min', 0);
    }
}
