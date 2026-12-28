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

class StudentLoginProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_admin_cannot_create_a_login_for_an_inactive_student(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Provisioning School', 'slug' => 'provisioning-school',
            'email' => 'provisioning-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'provisioning-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'INACTIVE-1',
            'name' => 'Inactive Student', 'class_name' => 'Class 1', 'status' => 'inactive',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'Inactive Student Login',
                'email' => 'inactive-student-login@example.test',
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
                'role' => 'student',
                'student_id' => $student->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A student login can only be created for an active student record.');

        $this->assertDatabaseMissing('users', ['email' => 'inactive-student-login@example.test']);
    }

    public function test_school_admin_can_create_a_login_for_an_active_student(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Active Provisioning School', 'slug' => 'active-provisioning-school',
            'email' => 'active-provisioning-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'active-provisioning-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'ACTIVE-1',
            'name' => 'Active Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'Active Student Login',
                'email' => 'active-student-login@example.test',
                'password' => 'StrongPassword123!',
                'password_confirmation' => 'StrongPassword123!',
                'role' => 'student',
                'student_id' => $student->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'student')
            ->assertJsonPath('data.student_id', $student->id);

        $this->assertDatabaseHas('users', [
            'email' => 'active-student-login@example.test',
            'student_id' => $student->id,
            'is_active' => true,
        ]);
    }
}
