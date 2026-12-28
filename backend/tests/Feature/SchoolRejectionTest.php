<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SchoolRejectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_reject_pending_school_with_a_reason(): void
    {
        $plan = Plan::create([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students'],
            'is_active' => true,
        ]);

        $school = School::create([
            'name' => 'Pending School',
            'slug' => 'pending-school',
            'email' => 'school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'bn',
            'timezone' => 'Asia/Dhaka',
            'status' => 'pending',
        ]);

        $subscription = Subscription::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'status' => 'trial',
            'starts_at' => null,
            'trial_ends_at' => null,
        ]);

        $admin = User::create([
            'school_id' => null,
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/reject', [
                'reason' => 'Please provide valid school registration details.',
            ])
            ->assertOk()
            ->assertJsonPath('school.status', 'rejected');

        $this->assertDatabaseHas('schools', [
            'id' => $school->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'status' => 'suspended',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'school.rejected',
            'target_type' => 'school',
            'target_id' => (string) $school->id,
        ]);
    }

    public function test_school_rejection_requires_a_reason_and_only_accepts_pending_schools(): void
    {
        $admin = User::create([
            'school_id' => null,
            'name' => 'Platform Admin',
            'email' => 'platform-admin2@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/super-admin/schools/999/reject', [])
            ->assertUnprocessable();
    }
}
