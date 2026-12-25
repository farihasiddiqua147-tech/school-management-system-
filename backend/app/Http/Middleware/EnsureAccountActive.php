<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->role !== 'super_admin' && PlatformSetting::first()?->maintenance_mode) {
            return response()->json(['message' => 'The platform is temporarily under maintenance. Please try again later.'], 503);
        }
        if ($user && !$user->is_active) {
            $user->currentAccessToken()?->delete();
            return response()->json(['message' => 'This account is disabled. Contact your school administrator.'], 403);
        }
        return $next($request);
    }
}
