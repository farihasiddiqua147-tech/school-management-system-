<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformSecurityAlert;
use App\Models\PlatformSetting;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function registerSchool(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:160'],
            'owner_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'locale' => ['sometimes', Rule::in(['en', 'bn'])],
            'plan_code' => ['sometimes', 'string', 'exists:plans,code'],
        ]);

        if (User::whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email already exists.']);
        }

        try {
            $school = DB::transaction(function () use ($data): School {
                $base = Str::slug($data['school_name']) ?: 'school';
                $slug = $base;
                $i = 2;
                while (School::where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$i++;
                }

                $country = strtoupper($data['country_code'] ?? 'BD');
                $school = School::create([
                    'name' => trim($data['school_name']),
                    'slug' => $slug,
                    'email' => strtolower($data['email']),
                    'country_code' => $country,
                    'currency' => strtoupper($data['currency'] ?? ($country === 'BD' ? 'BDT' : 'USD')),
                    'locale' => $data['locale'] ?? 'en',
                    'timezone' => $country === 'BD' ? 'Asia/Dhaka' : 'UTC',
                    'status' => 'pending',
                ]);

                User::create([
                    'school_id' => $school->id,
                    'name' => trim($data['owner_name']),
                    'email' => strtolower($data['email']),
                    'password' => Hash::make($data['password']),
                    'role' => 'school_admin',
                    'is_active' => true,
                ]);

                $plan = Plan::where('code', $data['plan_code'] ?? 'basic')
                    ->where('is_active', true)
                    ->first();
                if (!$plan) {
                    throw ValidationException::withMessages(['plan_code' => 'The selected plan is unavailable.']);
                }

                Subscription::create([
                    'school_id' => $school->id,
                    'plan_id' => $plan->id,
                    'status' => 'pending_approval',
                    'trial_ends_at' => null,
                ]);

                return $school;
            });
        } catch (QueryException $exception) {
            // The case-insensitive database index is the final protection against
            // concurrent registrations racing past the pre-validation lookup.
            if (str_contains($exception->getMessage(), 'users_email_lower_unique')
                || str_contains($exception->getMessage(), 'users_email_unique')) {
                throw ValidationException::withMessages(['email' => 'An account with this email already exists.']);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Registration received. School access starts after super-admin approval. A 30-day trial begins on approval.',
            'school' => $school,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string']]);
        $user = User::whereRaw('LOWER(email) = ?', [$data['email']])->where('is_active', true)->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            if (User::whereRaw('LOWER(email) = ?', [$data['email']])->where('role', 'super_admin')->exists()) {
                PlatformSecurityAlert::create([
                    'alert_type' => 'failed_super_admin_login',
                    'severity' => 'high',
                    'summary' => 'A failed sign-in attempt targeted a platform administrator account.',
                    'details' => ['email' => strtolower($data['email']), 'ip_address' => $request->ip()],
                    'status' => 'open',
                ]);
            }
            throw ValidationException::withMessages(['email' => 'The supplied credentials are incorrect.']);
        }
        if ($user->role !== 'super_admin' && PlatformSetting::first()?->maintenance_mode) {
            return response()->json(['message' => 'The platform is temporarily under maintenance. Please try again later.'], 503);
        }
        if ($user->role !== 'super_admin' && $user->school?->status === 'rejected') {
            return response()->json(['message' => 'School registration was rejected. Please contact platform support for clarification.'], 403);
        }
        if ($user->role !== 'super_admin' && (!$user->school || $user->school->status === 'pending')) {
            return response()->json(['message' => 'School registration is still awaiting approval.'], 403);
        }
        if ($user->role !== 'super_admin' && $user->school->status === 'suspended' && $user->role !== 'school_admin') {
            return response()->json(['message' => 'School access is suspended. Contact your school administrator.'], 403);
        }
        if ($user->role !== 'super_admin' && $user->school->status === 'active' && (!$user->school->subscription || !$user->school->subscription->isAccessible())) {
            return response()->json(['message' => 'The school subscription is inactive or expired.'], 403);
        }

        return response()->json([
            'token' => $user->createToken('school-login')->plainTextToken,
            'user' => $user->load(['school.subscription.plan', 'student', 'linkedStudents']),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->load(['school.subscription.plan', 'student', 'linkedStudents'])]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();
        return response()->json(['message' => 'Logged out successfully.']);
    }
}
