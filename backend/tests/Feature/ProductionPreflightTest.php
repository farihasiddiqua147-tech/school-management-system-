<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductionPreflightTest extends TestCase
{
    public function test_preflight_fails_when_debug_or_non_production_database_is_configured(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => true,
            'app.key' => 'base64:test',
            'app.url' => 'https://school.example.test',
            'database.default' => 'sqlite',
            'mail.default' => 'smtp',
            'school_sms.enabled' => false,
        ]);

        $this->artisan('app:production-preflight')->assertExitCode(1);
    }

    public function test_preflight_passes_with_critical_production_configuration(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:test',
            'app.url' => 'https://school.example.test',
            'database.default' => 'pgsql',
            'mail.default' => 'smtp',
            'school_sms.enabled' => false,
        ]);
        putenv('SUPER_ADMIN_EMAIL=admin@example.test');
        putenv('SUPER_ADMIN_PASSWORD=Long-Test-Password-123!');

        try {
            $this->artisan('app:production-preflight')->assertExitCode(0);
        } finally {
            putenv('SUPER_ADMIN_EMAIL');
            putenv('SUPER_ADMIN_PASSWORD');
        }
    }
}
