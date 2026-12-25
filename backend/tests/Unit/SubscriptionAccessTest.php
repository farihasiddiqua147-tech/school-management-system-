<?php

namespace Tests\\Unit;

use App\\Models\\Subscription;
use Tests\\TestCase;

class SubscriptionAccessTest extends TestCase
{
    public function test_trial_is_accessible_before_expiry(): void
    {
        $subscription = new Subscription([
            'status' => 'trial',
            'trial_ends_at' => now()->addDay(),
        ]);

        $this->assertTrue($subscription->isAccessible());
    }

    public function test_expired_trial_is_not_accessible(): void
    {
        $subscription = new Subscription([
            'status' => 'trial',
            'trial_ends_at' => now()->subMinute(),
        ]);

        $this->assertFalse($subscription->isAccessible());
    }

    public function test_active_paid_subscription_with_past_end_date_is_not_accessible(): void
    {
        $subscription = new Subscription([
            'status' => 'active',
            'ends_at' => now()->subMinute(),
        ]);

        $this->assertFalse($subscription->isAccessible());
    }
}
