<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsurePlatformAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $maintenance = (bool) PlatformSetting::query()->value('maintenance_mode');
        } catch (Throwable) {
            // Keep first install and migration commands accessible before settings exist.
            return $next($request);
        }

        if (!$maintenance || $this->isAllowedDuringMaintenance($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'The platform is temporarily unavailable for maintenance. Please try again shortly.',
                'maintenance_mode' => true,
            ], 503, ['Retry-After' => '300']);
        }

        return response()->view('maintenance', [], 503, ['Retry-After' => '300']);
    }

    private function isAllowedDuringMaintenance(Request $request): bool
    {
        return $request->is('super-admin-dashboard')
            || $request->is('api/super-admin/*')
            || $request->is('api/login')
            || $request->is('api/health')
            || $request->is('api/forgot-password')
            || $request->is('api/reset-password')
            || $request->is('password/*')
            || $request->is('up');
    }
}
