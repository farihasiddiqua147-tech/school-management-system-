<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiHealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson(['ok' => true, 'service' => 'school-saas-api'])
            ->assertJsonPath('checks.database', 'ok');
    }

    public function test_super_admin_dashboard_includes_language_selector(): void
    {
        $this->get('/super-admin-dashboard')
            ->assertOk()
            ->assertSee('id="admin-language"', false)
            ->assertSee('value="bn">বাংলা', false);
    }

    public function test_school_portal_contains_bilingual_login_labels(): void
    {
        $this->get('/school-portal')
            ->assertOk()
            ->assertSee('id="language"', false)
            ->assertSee('Register your school', false);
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
