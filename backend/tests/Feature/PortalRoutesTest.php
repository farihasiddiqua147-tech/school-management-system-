<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_main_school_and_platform_portals_are_available(): void
    {
        foreach ([
            '/' => 'School SaaS',
            '/register-school' => 'School SaaS',
            '/school-portal' => 'School Portal',
            '/subscription' => 'Subscription',
            '/super-admin-dashboard' => 'Super Admin',
            '/password/forgot' => 'Reset',
        ] as $uri => $expectedText) {
            $this->get($uri)->assertOk()->assertSee($expectedText, false);
        }
    }

    public function test_health_endpoint_reports_service_and_database_status(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('service', 'school-saas-api')
            ->assertJsonPath('checks.database', 'ok');
    }

    public function test_school_registration_stays_pending_and_trial_does_not_start_early(): void
    {
        Plan::create([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students', 'attendance'],
            'is_active' => true,
        ]);

        $this->postJson('/api/register-school', [
            'school_name' => 'Example School',
            'owner_name' => 'School Owner',
            'email' => 'owner@example.test',
            'password' => 'a-secure-password-123',
            'password_confirmation' => 'a-secure-password-123',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'bn',
            'plan_code' => 'basic',
        ])
            ->assertCreated()
            ->assertJsonPath('school.status', 'pending');

        $school = School::where('email', 'owner@example.test')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.test',
            'school_id' => $school->id,
            'role' => 'school_admin',
        ]);

        $subscription = Subscription::where('school_id', $school->id)->firstOrFail();
        $this->assertSame('pending_approval', $subscription->status);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertNull($subscription->starts_at);
    }

    public function test_school_registration_rejects_short_passwords(): void
    {
        Plan::create([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students'],
            'is_active' => true,
        ]);

        $this->postJson('/api/register-school', [
            'school_name' => 'Example School',
            'owner_name' => 'School Owner',
            'email' => 'owner@example.test',
            'password' => 'short',
            'password_confirmation' => 'short',
            'plan_code' => 'basic',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('schools', 0);
        $this->assertDatabaseCount('users', 0);
    }
}
