<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SchoolReactivationTest extends TestCase
{
    use RefreshDatabase;

    private function makePlatformAdmin(): User
    {
        return User::create([
            'name' => 'Platform Admin',
            'email' => 'reactivation-admin@example.test',
            'password' => 'a-long-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function makePlan(): Plan
    {
        return Plan::create([
            'name' => 'Standard',
            'code' => 'standard-reactivation',
            'monthly_price' => 799,
            'currency' => 'BDT',
            'student_limit' => 500,
            'features' => ['all_modules'],
            'is_active' => true,
        ]);
    }

    private function makeSchool(string $slug, string $status, Plan $plan): School
    {
        $school = School::create([
            'name' => 'School '.$slug,
            'slug' => $slug,
            'email' => $slug.'@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => $status,
        ]);

        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'status' => 'suspended',
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDays(10),
        ]);

        return $school;
    }

    public function test_super_admin_can_reactivate_a_suspended_school_with_a_fresh_subscription_period(): void
    {
        Notification::fake();
        $admin = $this->makePlatformAdmin();
        $plan = $this->makePlan();
        $school = $this->makeSchool('reactivate-me', 'suspended', $plan);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/reactivate', [
                'plan_id' => $plan->id,
                'days' => 45,
                'note' => 'Payment confirmed manually',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'School reactivated.')
            ->assertJsonPath('school.status', 'active')
            ->assertJsonPath('school.subscription.status', 'active');

        $this->assertSame('active', $school->fresh()->status);
        $this->assertTrue($school->fresh()->subscription->ends_at->isFuture());
        $remainingDays = now()->diffInDays($school->fresh()->subscription->ends_at);
        $this->assertGreaterThan(44, $remainingDays);
        $this->assertLessThanOrEqual(45, $remainingDays);
    }

    public function test_rejected_registration_cannot_be_reactivated_through_subscription_update(): void
    {
        $admin = $this->makePlatformAdmin();
        $plan = $this->makePlan();
        $school = $this->makeSchool('rejected-school', 'rejected', $plan);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/super-admin/schools/'.$school->id.'/subscription', [
                'plan_id' => $plan->id,
                'status' => 'active',
                'days' => 30,
            ])
            ->assertStatus(409);

        $this->assertSame('rejected', $school->fresh()->status);
        $this->assertSame('suspended', $school->fresh()->subscription->status);
    }

    public function test_only_super_admin_can_reactivate_a_school(): void
    {
        $plan = $this->makePlan();
        $school = $this->makeSchool('role-guard', 'suspended', $plan);
        $schoolAdmin = User::create([
            'school_id' => $school->id,
            'name' => 'School Admin',
            'email' => 'school-admin-reactivation@example.test',
            'password' => 'a-long-test-password',
            'role' => 'school_admin',
            'is_active' => true,
        ]);

        $this->actingAs($schoolAdmin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/reactivate', [
                'plan_id' => $plan->id,
            ])
            ->assertForbidden();

        $this->assertSame('suspended', $school->fresh()->status);
    }
}
