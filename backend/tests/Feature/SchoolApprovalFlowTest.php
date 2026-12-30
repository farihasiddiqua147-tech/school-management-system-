<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SchoolApprovalFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function superAdmin(): User
    {
        return User::create([
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.test',
            'password' => 'a-long-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    private function pendingSchool(): School
    {
        $plan = Plan::create([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students', 'attendance'],
            'is_active' => true,
        ]);

        $school = School::create([
            'name' => 'Test School',
            'slug' => 'test-school',
            'email' => 'school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'bn',
            'timezone' => 'Asia/Dhaka',
            'status' => 'pending',
        ]);

        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'status' => 'pending_approval',
        ]);

        return $school;
    }

    public function test_super_admin_approval_activates_school_and_starts_thirty_day_trial(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));
        $school = $this->pendingSchool();

        $response = $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/approve');

        $response->assertOk()
            ->assertJsonPath('school.status', 'active')
            ->assertJsonPath('school.subscription.status', 'trial');

        $subscription = $school->fresh()->subscription;
        $this->assertSame('active', $school->fresh()->status);
        $this->assertSame('trial', $subscription->status);
        $this->assertTrue($subscription->starts_at->equalTo(Carbon::now()));
        $this->assertTrue($subscription->trial_ends_at->equalTo(Carbon::now()->addDays(30)));
        $this->assertTrue($subscription->approved_at->equalTo(Carbon::now()));

    }

    public function test_super_admin_can_reject_only_pending_school_and_retain_records(): void
    {
        $school = $this->pendingSchool();
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/reject', ['reason' => 'Registration details could not be verified.'])
            ->assertOk()
            ->assertJsonPath('school.status', 'rejected')
            ->assertJsonPath('school.subscription.status', 'suspended');

        $this->assertSame('rejected', $school->fresh()->status);
        $this->assertSame('suspended', $school->fresh()->subscription->status);

        User::create([
            'school_id' => $school->id,
            'name' => 'Rejected School Owner',
            'email' => 'rejected-owner@example.test',
            'password' => 'school-owner-password',
            'role' => 'school_admin',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => 'rejected-owner@example.test',
            'password' => 'school-owner-password',
        ])->assertForbidden()
            ->assertJsonPath('message', 'School registration was rejected. Please contact platform support for clarification.');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/reject')
            ->assertStatus(409);
    }

    public function test_already_approved_school_cannot_be_approved_twice(): void
    {
        $school = $this->pendingSchool();
        $school->update(['status' => 'active']);
        $school->subscription()->update([
            'status' => 'trial',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays(30),
            'approved_at' => now(),
        ]);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/approve')
            ->assertStatus(409);

        $this->assertSame(1, Subscription::where('school_id', $school->id)->count());
    }

    public function test_school_approval_sends_sms_when_gateway_is_enabled(): void
    {
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/messages',
            'school_sms.token' => 'test-token',
            'school_sms.from' => 'SchoolSaaS',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['accepted' => true], 202)]);

        $school = $this->pendingSchool();
        $school->update(['phone' => '+8801700000000']);

        $this->actingAs($this->superAdmin(), 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/approve')
            ->assertOk();

        Http::assertSent(fn ($request) => $request['to'] === '+8801700000000'
            && str_contains($request['message'], 'Test School')
            && str_contains($request['message'], '30-day trial'));
    }

}
