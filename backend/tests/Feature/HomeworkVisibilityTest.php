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

class HomeworkVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_students_see_school_and_own_class_homework_but_not_other_students_work(): void
    {
        [$school, $admin] = $this->makeSchool();
        $classOneStudent = Student::create([
            'school_id' => $school->id, 'admission_number' => 'HW-1',
            'name' => 'Class One Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $classTwoStudent = Student::create([
            'school_id' => $school->id, 'admission_number' => 'HW-2',
            'name' => 'Class Two Student', 'class_name' => 'Class 2', 'status' => 'active',
        ]);
        $studentUser = User::create([
            'school_id' => $school->id, 'student_id' => $classOneStudent->id,
            'name' => 'Student Login', 'email' => 'homework-student@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'student', 'is_active' => true,
        ]);

        SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'homework',
            'title' => 'Class One Homework', 'payload' => ['description' => 'Read chapter one', 'class_name' => 'Class 1'],
            'status' => 'active',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'homework',
            'title' => 'School-wide Homework', 'payload' => ['description' => 'Bring a notebook'],
            'status' => 'active',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'homework',
            'title' => 'Class Two Homework', 'payload' => ['description' => 'Solve exercise two', 'class_name' => 'Class 2'],
            'status' => 'active',
        ]);
        SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'homework',
            'title' => 'Private Student Homework', 'payload' => ['description' => 'Extra work', 'student_id' => $classTwoStudent->id],
            'status' => 'active',
        ]);

        $this->actingAs($studentUser, 'sanctum')->getJson('/api/records/homework')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Class One Homework'])
            ->assertJsonFragment(['title' => 'School-wide Homework'])
            ->assertJsonMissing(['title' => 'Class Two Homework'])
            ->assertJsonMissing(['title' => 'Private Student Homework']);
    }

    public function test_guardian_without_linked_students_sees_no_homework_records(): void
    {
        [$school] = $this->makeSchool();
        $guardian = User::create([
            'school_id' => $school->id, 'name' => 'Unlinked Guardian',
            'email' => 'unlinked-guardian-homework@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'guardian', 'is_active' => true,
        ]);

        $this->actingAs($guardian, 'sanctum')->getJson('/api/records/homework')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    private function makeSchool(): array
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'homework-visibility', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Homework School', 'slug' => 'homework-visibility-school',
            'email' => 'homework-visibility@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'Homework Admin',
            'email' => 'homework-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        return [$school, $admin];
    }
}
