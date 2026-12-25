<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email = 'reset@example.test'): User
    {
        return User::create([
            'school_id' => null,
            'name' => 'Reset User',
            'email' => $email,
            'password' => Hash::make('OldStrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_forgot_password_returns_generic_message_and_sends_reset_notification(): void
    {
        Notification::fake();
        $user = $this->makeUser('Owner.MixedCase@example.test');

        $this->postJson('/api/forgot-password', ['email' => 'owner.mixedcase@example.test'])
            ->assertOk()
            ->assertJsonPath('message', 'If an active account exists for that email, a password reset link will be sent.');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_password_reset_changes_password_and_revokes_existing_api_tokens(): void
    {
        $user = $this->makeUser();
        $user->createToken('existing-session');
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/reset-password', [
            'email' => 'RESET@example.test',
            'token' => $token,
            'password' => 'NewStrongPassword456!',
            'password_confirmation' => 'NewStrongPassword456!',
        ])->assertOk()->assertJsonPath('message', 'Password reset successfully. You can now sign in with the new password.');

        $this->assertTrue(Hash::check('NewStrongPassword456!', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'OldStrongPassword123!'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'NewStrongPassword456!'])->assertOk();
    }

    public function test_expired_or_invalid_reset_token_is_rejected(): void
    {
        $this->makeUser();

        $this->postJson('/api/reset-password', [
            'email' => 'reset@example.test',
            'token' => 'invalid-token',
            'password' => 'NewStrongPassword456!',
            'password_confirmation' => 'NewStrongPassword456!',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'This password reset link is invalid or expired.');
    }
    public function test_password_reset_page_renders(): void
    {
        $this->get('/password/reset/example-token?email=reset%40example.test')
            ->assertOk()
            ->assertSee('Choose a new password')
            ->assertSee('reset@example.test');
    }

}
