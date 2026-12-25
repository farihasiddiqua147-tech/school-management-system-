<?php

namespace Tests\Feature;

use App\Models\School;
use App\Services\SchoolSmsNotifications;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SchoolSmsNotificationsTest extends TestCase
{
    public function test_school_approval_sends_sms_to_registered_school_phone_when_enabled(): void
    {
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/messages',
            'school_sms.token' => 'test-token',
            'school_sms.from' => 'SchoolSaaS',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['accepted' => true], 202)]);

        $school = new School(['name' => 'Meherpur Model School', 'phone' => '+8801700000000']);
        $school->id = 17;

        app(SchoolSmsNotifications::class)->schoolStatusChanged($school, 'approved');

        Http::assertSent(fn ($request) => $request['to'] === '+8801700000000'
            && str_contains($request['message'], 'Meherpur Model School')
            && str_contains($request['message'], '30-day trial'));
    }

    public function test_sms_notification_skips_missing_phone_and_disabled_gateway(): void
    {
        config(['school_sms.enabled' => false]);
        Http::fake();

        $school = new School(['name' => 'No Phone School', 'phone' => null]);
        app(SchoolSmsNotifications::class)->schoolStatusChanged($school, 'suspended');

        Http::assertNothingSent();
    }

    public function test_subscription_review_message_includes_decision_and_amount(): void
    {
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/messages',
            'school_sms.token' => '',
            'school_sms.from' => '',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['accepted' => true], 202)]);

        $school = new School(['name' => 'Test School', 'phone' => '+8801800000000']);
        app(SchoolSmsNotifications::class)->subscriptionPaymentReviewed($school, 'approve', 'Standard', '1200.00', 'BDT');

        Http::assertSent(fn ($request) => $request['to'] === '+8801800000000'
            && str_contains($request['message'], 'approved')
            && str_contains($request['message'], 'BDT 1200.00'));
    }
}
