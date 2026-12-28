<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;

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

    public function test_public_landing_uses_country_pricing_and_keeps_super_admin_separate(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('United States')
            ->assertSee('USD')
            ->assertDontSee('Super Admin');
    }

    public function test_maintenance_mode_blocks_public_pages_but_keeps_admin_access(): void
    {
        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
        ]);
        $settings->update(['maintenance_mode' => true]);

        $this->get('/')->assertStatus(503)->assertSee('maintenance');
        $this->getJson('/api/plans')->assertStatus(503)->assertJsonPath('maintenance_mode', true);
        $this->get('/super-admin-dashboard')->assertOk();
    }

    public function test_school_subscription_and_super_admin_portals_render(): void
    {
        $this->get('/school-portal')->assertOk();
        $this->get('/subscription')->assertOk();
        $this->get('/super-admin-dashboard')->assertOk();
    }
}
