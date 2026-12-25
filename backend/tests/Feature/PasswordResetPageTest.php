<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_recovery_page_renders(): void
    {
        $this->get('/password/forgot')
            ->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee('/api/forgot-password');
    }

    public function test_password_reset_page_renders_token_and_email_fields(): void
    {
        $this->get('/password/reset/example-token?email=owner%40example.test')
            ->assertOk()
            ->assertSee('example-token')
            ->assertSee('owner@example.test')
            ->assertSee('/api/reset-password');
    }
}
