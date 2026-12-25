<?php

namespace Tests\Feature;

use App\Services\SmsGateway;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsGatewayTest extends TestCase
{
    public function test_sms_is_disabled_by_default_and_does_not_make_a_request(): void
    {
        config(['school_sms.enabled' => false]);
        Http::fake();

        $this->assertFalse(app(SmsGateway::class)->send('+8801700000000', 'Test message'));
        Http::assertNothingSent();
    }

    public function test_configured_sms_gateway_sends_expected_payload_with_bearer_token(): void
    {
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'https://sms.example.test/v1/messages',
            'school_sms.token' => 'test-token',
            'school_sms.timeout' => 5,
            'school_sms.from' => 'SchoolSaaS',
        ]);
        Http::fake(['sms.example.test/*' => Http::response(['accepted' => true], 202)]);

        $this->assertTrue(app(SmsGateway::class)->send('+8801700000000', 'Your school account is approved.'));

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://sms.example.test/v1/messages'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request['to'] === '+8801700000000'
                && $request['message'] === 'Your school account is approved.'
                && $request['from'] === 'SchoolSaaS';
        });
    }

    public function test_sms_rejects_missing_recipient_or_message(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(SmsGateway::class)->send('', 'Hello');
    }

    public function test_enabled_sms_requires_https_endpoint(): void
    {
        config([
            'school_sms.enabled' => true,
            'school_sms.endpoint' => 'http://sms.example.test/messages',
        ]);

        $this->expectException(\RuntimeException::class);
        app(SmsGateway::class)->send('+8801700000000', 'Hello');
    }
}
