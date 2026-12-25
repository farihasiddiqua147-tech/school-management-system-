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

class StudentClassVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $plan = Plan::create([
            'name' => 'Full', 'code' => 'full', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Class Visibility School', 'slug' => 'class-visibility-school',
            'email' => 'class-visibility@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $classOne = Student::create([
            'school_id' => $school->id, 'admission_number' => 'CV-1',
            'name' => 'Class One Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $classTwo = Student::create([
            'school_id' => $school->id, 'admission_number' => 'CV-2',
            'name' => 'Class Two Student', 'class_name' => 'Class 2', 'status' => 'active',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id, 'student_id' => $classOne->id,
            'name' => 'Student Login', 'email' => 'class-student@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'student', 'is_active' => true,
        ]);
        $guardian = User::create([
            'school_id' => $school->id, 'name' => 'Guardian Login',
            'email' => 'class-guardian@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'guardian', 'is_active' => true,
        ]);
        $guardian->linkedStudents()->attach($classOne->id);

        foreach ([
            ['module' => 'classes', 'title' => 'Class 1 details', 'payload' => ['class_name' => 'Class 1']],
            ['module' => 'classes', 'title' => 'Class 2 details', 'payload' => ['class_name' => 'Class 2']],
            ['module' => 'routines', 'title' => 'Class 1 routine', 'payload' => ['class_name' => 'Class 1', 'subject' => 'Math']],
            ['module' => 'routines', 'title' => 'Class 2 routine', 'payload' => ['class_name' => 'Class 2', 'subject' => 'Science']],
        ] as $record) {
            SchoolRecord::create([
                'school_id' => $school->id, 'created_by' => $studentUser->id,
                'module' => $record['module'], 'title' => $record['title'],
                'payload' => $record['payload'], 'status' => 'active',
            ]);
        }

        return [$studentUser, $guardian];
    }

    public function test_student_only_sees_class_records_and_routines_for_their_class(): void
    {
        [$student] = $this->fixture();

        $this->actingAs($student, 'sanctum')->getJson('/api/records/classes')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class 1 details'])
            ->assertJsonMissing(['title' => 'Class 2 details']);

        $this->actingAs($student, 'sanctum')->getJson('/api/records/routines')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class 1 routine'])
            ->assertJsonMissing(['title' => 'Class 2 routine']);
    }

    public function test_guardian_only_sees_class_records_and_routines_for_linked_students(): void
    {
        [, $guardian] = $this->fixture();

        $this->actingAs($guardian, 'sanctum')->getJson('/api/records/classes')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class 1 details'])
            ->assertJsonMissing(['title' => 'Class 2 details']);

        $this->actingAs($guardian, 'sanctum')->getJson('/api/records/routines')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class 1 routine'])
            ->assertJsonMissing(['title' => 'Class 2 routine']);
    }
}
