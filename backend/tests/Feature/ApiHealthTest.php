<?php
namespace Tests\Feature;
use Tests\TestCase;
class ApiHealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson(['ok' => true, 'service' => 'school-saas-api']);
    }
}
