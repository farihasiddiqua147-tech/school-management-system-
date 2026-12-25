<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['students', 'attendance', 'classes', 'notices'], 'is_active' => true,
        ]);
    }

    public function test_school_registration_waits_for_approval_and_does_not_issue_a_token(): void
    {
        $response = $this->postJson('/api/register-school', [
            'school_name' => 'New Learning School',
            'owner_name' => 'School Owner',
            'email' => 'owner@example.test',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'plan_code' => 'basic',
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('school.status', 'pending');

        $school = School::where('slug', 'new-learning-school')->firstOrFail();
        $this->assertSame('pending_approval', $school->subscription->status);
        $this->postJson('/api/login', ['email' => 'owner@example.test', 'password' => 'StrongPassword123!'])->assertForbidden();
    }

    public function test_super_admin_approval_starts_a_30_day_trial(): void
    {
        $school = School::create([
            'name' => 'Approved School', 'slug' => 'approved-school', 'email' => 'approved@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka', 'status' => 'pending',
        ]);
        User::create([
            'school_id' => $school->id, 'name' => 'Owner', 'email' => 'owner-approved@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        Subscription::create(['school_id' => $school->id, 'plan_id' => Plan::firstOrFail()->id, 'status' => 'pending_approval']);
        $superAdmin = User::create([
            'school_id' => null, 'name' => 'Platform Admin', 'email' => 'platform@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'super_admin', 'is_active' => true,
        ]);

        $this->actingAs($superAdmin, 'sanctum')->postJson('/api/super-admin/schools/'.$school->id.'/approve')
            ->assertOk()
            ->assertJsonPath('school.status', 'active');

        $subscription = $school->fresh()->subscription;
        $this->assertSame('trial', $subscription->status);
        $this->assertTrue($subscription->trial_ends_at->between(now()->addDays(29), now()->addDays(31)));
    }
}
