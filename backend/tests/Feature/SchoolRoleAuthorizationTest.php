<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $email,
            'password' => 'a-long-test-password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_unauthenticated_requests_cannot_list_students(): void
    {
        $this->getJson('/api/students')->assertUnauthorized();
    }

    public function test_teacher_cannot_manage_school_user_accounts(): void
    {
        $teacher = $this->account('teacher', 'teacher-role@example.test');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/users', [
                'name' => 'New Teacher',
                'email' => 'new-teacher@example.test',
                'password' => 'a-long-test-password',
                'password_confirmation' => 'a-long-test-password',
                'role' => 'teacher',
            ])
            ->assertForbidden();
    }

    public function test_student_cannot_manage_school_user_accounts(): void
    {
        $student = $this->account('student', 'student-role@example.test');

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/users')
            ->assertForbidden();
    }

    public function test_accountant_cannot_create_student_records(): void
    {
        $accountant = $this->account('accountant', 'accountant-role@example.test');

        $this->actingAs($accountant, 'sanctum')
            ->postJson('/api/students', [
                'name' => 'Not Allowed',
                'admission_number' => 'TEST-001',
                'class_name' => 'Class 5',
            ])
            ->assertForbidden();
    }
}
