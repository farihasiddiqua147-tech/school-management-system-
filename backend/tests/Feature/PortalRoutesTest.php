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

    protected function setUp(): void
    {
        parent::setUp();

        Plan::create([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students', 'attendance'],
            'is_active' => true,
        ]);
    }

    public function test_school_registration_stays_pending_and_trial_does_not_start_early(): void
    {
        $this->postJson('/api/register-school', [
            'school_name' => 'Example School',
            'owner_name' => 'School Owner',
            'email' => 'owner@example.test',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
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

    public function test_school_registration_rejects_short_passwords_without_creating_records(): void
    {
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
