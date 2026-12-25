<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function existingSchool(): School
    {
        return School::create([
            'name' => 'Authorization School',
            'slug' => 'authorization-school',
            'email' => 'authorization-school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'pending',
        ]);
    }

    public function test_school_approval_requires_authentication(): void
    {
        $school = $this->existingSchool();
        $response = $this->postJson('/api/super-admin/schools/'.$school->id.'/approve');

        $response->assertUnauthorized();
    }

    public function test_school_admin_cannot_access_platform_school_approval(): void
    {
        $user = User::create([
            'name' => 'School Admin',
            'email' => 'school-admin@example.test',
            'password' => 'a-long-test-password',
            'role' => 'school_admin',
            'is_active' => true,
        ]);

        $school = $this->existingSchool();
        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/approve');

        $response->assertForbidden();
    }

    public function test_teacher_cannot_access_platform_school_approval(): void
    {
        $user = User::create([
            'name' => 'Teacher',
            'email' => 'teacher@example.test',
            'password' => 'a-long-test-password',
            'role' => 'teacher',
            'is_active' => true,
        ]);

        $school = $this->existingSchool();
        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/approve');

        $response->assertForbidden();
    }
}
