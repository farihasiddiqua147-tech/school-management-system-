<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeLegacyAttendance(): array
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Backfill School', 'slug' => 'backfill-school',
            'email' => 'backfill-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Backfill Admin',
            'email' => 'backfill-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'BF-1',
            'name' => 'Backfill Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $record = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $admin->id,
            'module' => 'attendance',
            'title' => 'Daily attendance',
            'payload' => ['student_id' => $student->id],
            'record_date' => '2026-12-25',
            'status' => 'present',
        ]);

        return compact('school', 'admin', 'student', 'record');
    }

    public function test_backfill_is_idempotent_and_dry_run_does_not_write(): void
    {
        $data = $this->makeLegacyAttendance();

        $this->assertSame(0, Artisan::call('school:backfill-attendance', ['--dry-run' => true]));
        $this->assertDatabaseCount('attendance_records', 0);

        $this->assertSame(0, Artisan::call('school:backfill-attendance'));
        $this->assertDatabaseCount('attendance_records', 1);
        $normalized = AttendanceRecord::firstOrFail();
        $this->assertSame($data['school']->id, $normalized->school_id);
        $this->assertSame($data['student']->id, $normalized->student_id);
        $this->assertSame($data['record']->id, $normalized->source_record_id);
        $this->assertSame('2026-12-25', $normalized->attendance_date->toDateString());

        $this->assertSame(0, Artisan::call('school:backfill-attendance'));
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_backfill_refuses_invalid_rows_without_partial_writes(): void
    {
        $data = $this->makeLegacyAttendance();
        SchoolRecord::create([
            'school_id' => $data['school']->id,
            'created_by' => $data['admin']->id,
            'module' => 'attendance',
            'title' => 'Invalid legacy attendance',
            'payload' => ['student_id' => 999999],
            'record_date' => '2026-12-26',
            'status' => 'present',
        ]);

        $this->assertSame(1, Artisan::call('school:backfill-attendance'));
        $this->assertDatabaseCount('attendance_records', 0);
    }
}
