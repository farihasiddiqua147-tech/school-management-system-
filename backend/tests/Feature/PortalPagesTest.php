<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_landing_and_registration_pages_render(): void
    {
        $this->get('/')->assertOk();
        $this->get('/register-school')->assertOk();
    }

    public function test_school_subscription_and_super_admin_portals_render(): void
    {
        $this->get('/school-portal')->assertOk();
        $this->get('/subscription')->assertOk();
        $this->get('/super-admin-dashboard')->assertOk();
    }
}
