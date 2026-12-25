<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class ApiHealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson(['ok' => true, 'service' => 'school-saas-api']);
    }

    public function test_school_and_platform_api_endpoints_require_authentication(): void
    {
        foreach ([
            '/api/me',
            '/api/dashboard',
            '/api/students',
            '/api/school',
            '/api/records/notices',
            '/api/super-admin/settings',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized();
        }
    }
}
