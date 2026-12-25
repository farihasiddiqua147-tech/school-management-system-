<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_approval_requires_authentication(): void
    {
        $response = $this->postJson('/api/super-admin/schools/1/approve');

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

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/super-admin/schools/1/approve');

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

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/super-admin/schools/1/approve');

        $response->assertForbidden();
    }
}
