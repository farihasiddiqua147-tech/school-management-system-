<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentReactivationPlanLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_reactivation_cannot_exceed_the_plan_student_limit(): void
    {
        $plan = Plan::create([
            'name' => 'Single Student', 'code' => 'single-student-limit', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 1,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Reactivation Limit School', 'slug' => 'reactivation-limit-school',
            'email' => 'reactivation-limit-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'reactivation-limit-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        Student::create([
            'school_id' => $school->id, 'admission_number' => 'LIMIT-ACTIVE',
            'name' => 'Already Active', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'LIMIT-INACTIVE',
            'name' => 'To Reactivate', 'class_name' => 'Class 1', 'status' => 'inactive',
        ]);
        $login = User::create([
            'school_id' => $school->id, 'student_id' => $student->id,
            'name' => 'Student Login', 'email' => 'reactivation-limit-student@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student', 'is_active' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/students/'.$student->id, ['status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Your current plan student limit has been reached. Upgrade the plan to reactivate this student.');

        $this->assertDatabaseHas('students', ['id' => $student->id, 'status' => 'inactive']);
        $this->assertDatabaseHas('users', ['id' => $login->id, 'is_active' => false]);
    }
}
