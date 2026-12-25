<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function requestLink(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        // Use a case-insensitive lookup, then pass the exact stored address to
        // Laravel's broker so legacy mixed-case accounts can reset passwords.
        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])
            ->where('is_active', true)
            ->first();

        if ($user) {
            try {
                Password::sendResetLink(['email' => $user->email]);
            } catch (\Throwable $exception) {
                // Preserve the generic response even when mail delivery fails,
                // avoiding an account-existence side channel through SMTP errors.
                Log::warning('Password reset email could not be sent.', [
                    'user_id' => $user->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        // Do not reveal whether the submitted email belongs to an account.
        return response()->json([
            'message' => 'If an active account exists for that email, a password reset link will be sent.',
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);

        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])
            ->where('is_active', true)
            ->first();

        if (!$user) {
            return response()->json(['message' => 'This password reset link is invalid or expired.'], 422);
        }

        $status = Password::reset([
            'email' => $user->email,
            'token' => $data['token'],
            'password' => $data['password'],
            'password_confirmation' => $data['password_confirmation'],
        ], function (User $resetUser) use ($data): void {
            $resetUser->forceFill([
                'password' => Hash::make($data['password']),
                'remember_token' => Str::random(60),
            ])->save();

            // A password reset invalidates every existing API session.
            $resetUser->tokens()->delete();
            event(new PasswordReset($resetUser));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'This password reset link is invalid or expired.'], 422);
        }

        return response()->json([
            'message' => 'Password reset successfully. You can now sign in with the new password.',
        ]);
    }
}
