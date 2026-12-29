<?php

namespace Tests\Feature;

use Tests\TestCase;

class PortalRoutesTest extends TestCase
{
    /**
     * The public site and all role portals must ship together in the same
     * Laravel application; they must not accidentally regress to 404 pages.
     */
    public function test_main_school_and_platform_portals_are_available(): void
    {
        foreach ([
            '/' => 'School SaaS',
            '/register-school' => 'School SaaS',
            '/school-portal' => 'School Portal',
            '/subscription' => 'Subscription',
            '/super-admin-dashboard' => 'Super Admin',
            '/password/forgot' => 'Reset',
        ] as $uri => $expectedText) {
            $response = $this->get($uri);

            $response->assertOk();
            $response->assertSee($expectedText, false);
        }
    }

    public function test_health_endpoint_reports_service_and_database_status(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('service', 'school-saas-api')
            ->assertJsonPath('checks.database', 'ok');
    }
}
