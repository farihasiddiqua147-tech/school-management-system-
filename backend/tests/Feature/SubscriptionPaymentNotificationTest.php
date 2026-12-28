<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentRequest;
use App\Models\User;
use App\Notifications\SubscriptionPaymentReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SubscriptionPaymentNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function paymentReviewFixture(string $suffix = 'approved'): array
    {
        $plan = Plan::create([
            'name' => 'Standard', 'code' => 'standard', 'monthly_price' => 799,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Notification School', 'slug' => 'notification-school-'.$suffix,
            'email' => 'notification-school-'.$suffix.'@example.test',
            'phone' => '+8801800000000', 'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en',
            'timezone' => 'Asia/Dhaka', 'status' => 'suspended',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'expired',
            'starts_at' => now()->subDays(31), 'ends_at' => now()->subDay(),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Owner',
            'email' => 'notification-owner-'.$suffix.'@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $superAdmin = User::create([
            'school_id' => null, 'name' => 'Platform Admin',
            'email' => 'notification-platform-'.$suffix.'@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin', 'is_active' => true,
        ]);
        $payment = SubscriptionPaymentRequest::create([
            'school_id' => $school->id, 'plan_id' => $plan->id,
            'method' => 'bkash', 'transaction_reference' => 'NOTIFY-'.$suffix,
            'amount' => 799, 'currency' => 'BDT', 'status' => 'pending',
        ]);
        return [$school, $admin, $superAdmin, $payment];
    }

    public function test_approved_subscription_payment_notifies_school_admin(): void
    {
        Notification::fake();
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture();

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'approve', 'review_note' => 'Reference verified',
            ])->assertOk();

        Notification::assertSentTo($admin, SubscriptionPaymentReviewed::class, function (SubscriptionPaymentReviewed $notification): bool {
            return $notification->decision === 'approve'
                && $notification->schoolName === 'Notification School'
                && $notification->planName === 'Standard'
                && $notification->currency === 'BDT'
                && $notification->reviewNote === 'Reference verified';
        });
    }

    public function test_rejected_subscription_payment_notifies_school_admin(): void
    {
        Notification::fake();
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture('rejected');

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'reject', 'review_note' => 'Could not verify reference',
            ])->assertOk();

        Notification::assertSentTo($admin, SubscriptionPaymentReviewed::class, function (SubscriptionPaymentReviewed $notification): bool {
            return $notification->decision === 'reject'
                && $notification->reviewNote === 'Could not verify reference';
        });
    }

    public function test_payment_approval_cannot_reactivate_a_rejected_school(): void
    {
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture('rejected-school');
        $school->update(['status' => 'rejected']);

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'approve', 'review_note' => 'Reference verified',
            ])->assertStatus(409)
            ->assertJsonPath('message', 'A rejected school registration cannot be reactivated by payment approval.');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('rejected', $school->fresh()->status);
        $this->assertSame('expired', $school->fresh()->subscription->status);
    }

    public function test_mail_transport_failure_does_not_reverse_the_payment_review(): void
    {
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture('mail-failure');
        \Illuminate\Support\Facades\Notification::shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'approve', 'review_note' => 'Reference verified',
            ])->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame('active', $school->fresh()->status);
        $this->assertSame('active', $school->fresh()->subscription->status);
    }


    public function test_payment_review_sends_sms_when_gateway_is_enabled(): void
    {
        Notification::fake();
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/messages',
            'school_sms.token' => 'test-token',
            'school_sms.from' => 'SchoolSaaS',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['accepted' => true], 202)]);
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture('sms-approved');

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'approve', 'review_note' => 'Reference verified',
            ])->assertOk();

        Http::assertSent(fn ($request) => $request['to'] === '+8801800000000'
            && str_contains($request['message'], 'approved')
            && str_contains($request['message'], 'BDT 799.00'));
        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame('active', $school->fresh()->subscription->status);
    }

    public function test_sms_provider_failure_does_not_reverse_payment_review(): void
    {
        Notification::fake();
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/messages',
            'school_sms.token' => 'test-token',
            'school_sms.from' => 'SchoolSaaS',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['error' => 'temporary failure'], 500)]);
        [$school, $admin, $superAdmin, $payment] = $this->paymentReviewFixture('sms-failure');

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
                'decision' => 'approve', 'review_note' => 'Reference verified',
            ])->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame('active', $school->fresh()->status);
        $this->assertSame('active', $school->fresh()->subscription->status);
    }

}
