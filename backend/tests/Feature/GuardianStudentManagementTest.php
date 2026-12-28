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

class GuardianStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $slug): array
    {
        $plan = Plan::create([
            'name' => 'Standard '.$slug,
            'code' => 'standard-'.$slug,
            'monthly_price' => 799,
            'currency' => 'BDT',
            'student_limit' => 500,
            'features' => ['all_modules'],
            'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'School '.$slug,
            'slug' => $slug,
            'email' => $slug.'@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'status' => 'trial',
            'starts_at' => now()->subDay(),
            'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id,
            'name' => 'Admin '.$slug,
            'email' => $slug.'-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin',
            'is_active' => true,
        ]);
        return [$school, $admin];
    }

    public function test_school_admin_can_update_guardian_links_within_their_school(): void
    {
        [$school, $admin] = $this->makeSchool('guardian-links');
        $first = Student::create([
            'school_id' => $school->id, 'admission_number' => 'GL-1',
            'name' => 'First Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $second = Student::create([
            'school_id' => $school->id, 'admission_number' => 'GL-2',
            'name' => 'Second Student', 'class_name' => 'Class 2', 'status' => 'active',
        ]);
        $guardian = User::create([
            'school_id' => $school->id, 'name' => 'Guardian',
            'email' => 'guardian-links@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'guardian', 'is_active' => true,
        ]);
        $guardian->linkedStudents()->attach($first->id);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/users/'.$guardian->id.'/guardian-students', [
                'student_ids' => [$first->id, $second->id],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Guardian student links updated.')
            ->assertJsonCount(2, 'data.linked_students');

        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $guardian->fresh()->linkedStudents()->pluck('students.id')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function test_guardian_links_cannot_reference_another_school_student(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('guardian-owner');
        [$schoolB] = $this->makeSchool('guardian-other');
        $foreignStudent = Student::create([
            'school_id' => $schoolB->id, 'admission_number' => 'FOREIGN-1',
            'name' => 'Foreign Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $guardian = User::create([
            'school_id' => $schoolA->id, 'name' => 'Guardian',
            'email' => 'guardian-owner@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'guardian', 'is_active' => true,
        ]);

        $this->actingAs($adminA, 'sanctum')
            ->patchJson('/api/users/'.$guardian->id.'/guardian-students', [
                'student_ids' => [$foreignStudent->id],
            ])
            ->assertUnprocessable();

        $this->assertCount(0, $guardian->fresh()->linkedStudents);
    }

    public function test_school_admin_cannot_use_guardian_link_route_for_a_teacher(): void
    {
        [$school, $admin] = $this->makeSchool('guardian-role-guard');
        $teacher = User::create([
            'school_id' => $school->id, 'name' => 'Teacher',
            'email' => 'guardian-role-teacher@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'teacher', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'GR-1',
            'name' => 'Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/users/'.$teacher->id.'/guardian-students', [
                'student_ids' => [$student->id],
            ])
            ->assertNotFound();
    }
}
