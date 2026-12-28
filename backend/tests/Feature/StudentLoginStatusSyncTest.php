<?php

namespace Tests\\Feature;

use App\\Models\\Plan;
use App\\Models\\School;
use App\\Models\\Student;
use App\\Models\\Subscription;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class StudentLoginStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_student_status_disables_and_reenables_the_linked_login(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'student-status-sync', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Status Sync School', 'slug' => 'status-sync-school',
            'email' => 'status-sync-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'status-sync-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'SYNC-1',
            'name' => 'Status Sync Student', 'class_name' => 'Class 5', 'status' => 'active',
        ]);
        $login = User::create([
            'school_id' => $school->id, 'student_id' => $student->id,
            'name' => 'Student Login', 'email' => 'status-sync-student@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student', 'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/students/'.$student->id, ['status' => 'inactive'])
            ->assertOk();
        $this->assertDatabaseHas('users', ['id' => $login->id, 'is_active' => false]);

        $this->patchJson('/api/students/'.$student->id, ['status' => 'active'])
            ->assertOk();
        $this->assertDatabaseHas('users', ['id' => $login->id, 'is_active' => true]);
    }
}
