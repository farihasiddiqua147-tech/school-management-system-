<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetMailFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_mail_delivery_failure_does_not_reveal_account_existence(): void
    {
        User::create([
            'school_id' => null,
            'name' => 'Reset User',
            'email' => 'reset-mail-failure@example.test',
            'password' => Hash::make('OldStrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        Password::shouldReceive('sendResetLink')
            ->once()
            ->andThrow(new \RuntimeException('SMTP unavailable'));
        Log::shouldReceive('warning')
            ->once()
            ->with('Password reset email could not be sent.', \Mockery::type('array'));

        $this->postJson('/api/forgot-password', [
            'email' => 'reset-mail-failure@example.test',
        ])->assertOk()->assertJsonPath(
            'message',
            'If an active account exists for that email, a password reset link will be sent.'
        );
    }
}
