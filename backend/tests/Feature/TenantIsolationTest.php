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

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSchool(string $slug): array
    {
        $plan = Plan::firstOrCreate(['code' => 'basic'], [
            'name' => 'Basic', 'monthly_price' => 499, 'currency' => 'BDT',
            'student_limit' => 300, 'features' => ['students', 'notices'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'School '.$slug, 'slug' => $slug, 'email' => $slug.'@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en',
            'timezone' => 'Asia/Dhaka', 'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $user = User::create([
            'school_id' => $school->id, 'name' => 'Admin '.$slug, 'email' => $slug.'-admin@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        return [$school, $user];
    }

    public function test_student_list_is_scoped_to_authenticated_school(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('alpha');
        [$schoolB] = $this->makeSchool('beta');
        Student::create(['school_id' => $schoolA->id, 'admission_number' => 'A-1', 'name' => 'Alpha Student', 'class_name' => 'Class 1', 'status' => 'active']);
        Student::create(['school_id' => $schoolB->id, 'admission_number' => 'B-1', 'name' => 'Beta Student', 'class_name' => 'Class 1', 'status' => 'active']);

        $this->actingAs($adminA, 'sanctum')->getJson('/api/students')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Alpha Student'])
            ->assertJsonMissing(['name' => 'Beta Student']);
    }

    public function test_school_records_are_scoped_to_authenticated_school(): void
    {
        [$schoolA, $adminA] = $this->makeSchool('gamma');
        [$schoolB, $adminB] = $this->makeSchool('delta');
        SchoolRecord::create(['school_id' => $schoolA->id, 'created_by' => $adminA->id, 'module' => 'notices', 'title' => 'Alpha notice', 'status' => 'active']);
        SchoolRecord::create(['school_id' => $schoolB->id, 'created_by' => $adminB->id, 'module' => 'notices', 'title' => 'Beta notice', 'status' => 'active']);

        $this->actingAs($adminA, 'sanctum')->getJson('/api/records/notices')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Alpha notice'])
            ->assertJsonMissing(['title' => 'Beta notice']);
    }

    public function test_pending_school_cannot_access_school_data(): void
    {
        [$school, $admin] = $this->makeSchool('epsilon');
        $school->update(['status' => 'pending']);

        $this->actingAs($admin, 'sanctum')->getJson('/api/students')->assertForbidden();
    }
}
