<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminOverviewMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_counts_active_subscribers_and_keeps_revenue_separated_by_currency(): void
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
            'name' => 'Active School',
            'slug' => 'active-school',
            'email' => 'active-school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->addDays(25),
        ]);

        SubscriptionPaymentRequest::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BDT-APPROVED-001',
            'amount' => 999,
            'currency' => 'BDT',
            'status' => 'approved',
        ]);

        SubscriptionPaymentRequest::create([
            'school_id' => $school->id,
            'plan_id' => $plan->id,
            'method' => 'bank_transfer',
            'transaction_reference' => 'USD-PENDING-001',
            'amount' => 19,
            'currency' => 'USD',
            'status' => 'pending',
        ]);

        $admin = User::create([
            'school_id' => null,
            'name' => 'Platform Admin',
            'email' => 'overview-admin@example.test',
            'password' => 'StrongPassword123!',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/super-admin/overview')
            ->assertOk()
            ->assertJsonPath('subscribers', 1)
            ->assertJsonPath('revenue_by_currency.0.currency', 'BDT')
            ->assertJsonPath('revenue_by_currency.0.amount', 999)
            ->assertJsonMissingPath('revenue_by_currency.1');
    }
}
