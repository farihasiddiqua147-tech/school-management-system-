<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

class SmsGateway
{
    /**
     * Send an SMS through a configured JSON/HTTP provider.
     *
     * The provider must accept a JSON payload with "to", "message", and optionally "from".
     * The gateway is disabled by default; no message is sent until explicitly enabled.
     */
    public function send(string $to, string $message): bool
    {
        $to = trim($to);
        $message = trim($message);

        if ($to === '' || $message === '') {
            throw new InvalidArgumentException('A recipient and non-empty message are required.');
        }

        if (! config('school_sms.enabled')) {
            return false;
        }

        $endpoint = trim((string) config('school_sms.endpoint'));
        if ($endpoint === '' || ! filter_var($endpoint, FILTER_VALIDATE_URL) || ! in_array(parse_url($endpoint, PHP_URL_SCHEME), ['https'], true)) {
            throw new RuntimeException('SMS is enabled but SCHOOL_SMS_ENDPOINT is not a valid HTTPS URL.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('school_sms.timeout', 10)));

        $token = trim((string) config('school_sms.token'));
        if ($token !== '') {
            $request = $request->withToken($token);
        }

        $payload = ['to' => $to, 'message' => $message];
        $from = trim((string) config('school_sms.from'));
        if ($from !== '') {
            $payload['from'] = $from;
        }

        $request->post($endpoint, $payload)->throw();

        return true;
    }
}
