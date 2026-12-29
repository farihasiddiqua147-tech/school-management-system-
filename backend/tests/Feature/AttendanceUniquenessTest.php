<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceUniquenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_cannot_receive_duplicate_attendance_for_the_same_date(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Attendance School', 'slug' => 'attendance-school',
            'email' => 'attendance-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Attendance Admin',
            'email' => 'attendance-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'AT-1',
            'name' => 'Attendance Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);

        $payload = [
            'title' => 'Daily attendance',
            'record_date' => '2026-12-25',
            'status' => 'present',
            'payload' => ['student_id' => $student->id],
        ];

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/attendance', $payload)
            ->assertCreated()
            ->assertJsonPath('data.record_date', '2026-12-25T00:00:00.000000Z');

        $this->postJson('/api/records/attendance', $payload)
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'An attendance record already exists for this student on this date.']);

        $this->assertDatabaseCount('school_records', 1);
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'school_id' => $school->id,
            'student_id' => $student->id,
            'source_record_id' => SchoolRecord::where('school_id', $school->id)->where('module', 'attendance')->value('id'),
            'status' => 'present',
        ]);
        $this->assertSame('2026-12-25', \App\Models\AttendanceRecord::where('source_record_id', SchoolRecord::where('school_id', $school->id)->where('module', 'attendance')->value('id'))->firstOrFail()->attendance_date->toDateString());

        $this->getJson('/api/records/attendance?from_date=2026-12-25&to_date=2026-12-25&student_id='.$student->id.'&class_name=Class%201')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/records/attendance?from_date=2026-12-26&to_date=2026-12-25')
            ->assertStatus(422);

        $attendanceId = (int) SchoolRecord::where('school_id', $school->id)
            ->where('module', 'attendance')->value('id');
        $this->patchJson('/api/records/attendance/'.$attendanceId, ['status' => 'absent'])
            ->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'source_record_id' => $attendanceId,
            'status' => 'absent',
        ]);

        // Restore the status before the direct duplicate constraint check.
        $this->patchJson('/api/records/attendance/'.$attendanceId, ['status' => 'present'])
            ->assertOk();

        // The database constraint also protects against concurrent writes that
        // could bypass the controller's pre-insert duplicate check.
        $this->expectException(QueryException::class);
        SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $admin->id,
            'module' => 'attendance',
            'title' => 'Direct duplicate',
            'payload' => ['student_id' => $student->id],
            'record_date' => '2026-12-25',
            'status' => 'present',
        ]);
    }
}
