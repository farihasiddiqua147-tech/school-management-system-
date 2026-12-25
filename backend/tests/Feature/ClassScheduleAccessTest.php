<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClassScheduleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_only_read_routines_for_their_class(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 100,
            'features' => ['students', 'classes', 'notices'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Schedule Access School', 'slug' => 'schedule-access-school',
            'email' => 'schedule-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $studentRecord = Student::create([
            'school_id' => $school->id, 'admission_number' => 'SCH-1',
            'name' => 'Class One Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $student = User::create([
            'school_id' => $school->id, 'student_id' => $studentRecord->id,
            'name' => 'Student Login', 'email' => 'schedule-student@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'student', 'is_active' => true,
        ]);
        foreach ([
            ['title' => 'Class 1 Math', 'payload' => ['class_name' => 'Class 1', 'subject' => 'Math', 'start_time' => '09:00', 'end_time' => '10:00']],
            ['title' => 'Class 2 Science', 'payload' => ['class_name' => 'Class 2', 'subject' => 'Science', 'start_time' => '10:00', 'end_time' => '11:00']],
        ] as $routine) {
            SchoolRecord::create([
                'school_id' => $school->id, 'created_by' => $student->id,
                'module' => 'routines', 'status' => 'active',
            ] + $routine);
        }

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/records/routines')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class 1 Math'])
            ->assertJsonMissing(['title' => 'Class 2 Science']);
    }
}
