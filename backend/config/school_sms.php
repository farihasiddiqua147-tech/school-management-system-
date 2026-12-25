<?php

return [
    // SMS delivery is deliberately disabled until a provider endpoint and credentials are configured.
    'enabled' => (bool) env('SCHOOL_SMS_ENABLED', false),
    'endpoint' => env('SCHOOL_SMS_ENDPOINT'),
    'token' => env('SCHOOL_SMS_TOKEN'),
    'timeout' => (int) env('SCHOOL_SMS_TIMEOUT', 10),
    'from' => env('SCHOOL_SMS_FROM'),
];
