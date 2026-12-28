<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminOverviewMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_includes_subscriber_revenue_registration_and_activity_metrics(): void
    {
        $admin = User::create([
            'name' => 'Platform Admin',
            'email' => 'overview-admin@example.test',
            'password' => 'a-long-test-password',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        School::create([
            'name' => 'Pending Overview School',
            'slug' => 'pending-overview-school',
            'email' => 'pending-overview-school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/super-admin/overview')
            ->assertOk()
            ->assertJsonPath('schools.total', 1)
            ->assertJsonPath('schools.pending', 1)
            ->assertJsonPath('subscribers.total', 0)
            ->assertJsonPath('subscribers.active', 0)
            ->assertJsonPath('subscribers.trial', 0)
            ->assertJsonPath('revenue_by_currency', [])
            ->assertJsonCount(1, 'recent_registrations')
            ->assertJsonPath('recent_registrations.0.name', 'Pending Overview School')
            ->assertJsonPath('recent_activity', []);
    }
}
