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

class AttendanceUpdateUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_update_cannot_duplicate_another_students_daily_record(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Attendance Update School', 'slug' => 'attendance-update-school',
            'email' => 'attendance-update-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Attendance Admin',
            'email' => 'attendance-update-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $firstStudent = Student::create([
            'school_id' => $school->id, 'admission_number' => 'AU-1',
            'name' => 'First Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $secondStudent = Student::create([
            'school_id' => $school->id, 'admission_number' => 'AU-2',
            'name' => 'Second Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/attendance', [
            'title' => 'First attendance', 'record_date' => '2026-12-25', 'status' => 'present',
            'payload' => ['student_id' => $firstStudent->id],
        ])->assertCreated();

        $second = $this->postJson('/api/records/attendance', [
            'title' => 'Second attendance', 'record_date' => '2026-12-25', 'status' => 'present',
            'payload' => ['student_id' => $secondStudent->id],
        ])->assertCreated();

        $this->patchJson('/api/records/attendance/'.$second->json('data.id'), [
            'payload' => ['student_id' => $firstStudent->id],
        ])->assertStatus(409);

        $this->assertDatabaseCount('school_records', 2);
    }
}
