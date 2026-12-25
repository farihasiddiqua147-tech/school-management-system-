<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function show(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'ok' => false,
                'service' => 'school-saas-api',
                'checks' => ['database' => 'unavailable'],
            ], 503);
        }

        return response()->json([
            'ok' => true,
            'service' => 'school-saas-api',
            'checks' => ['database' => 'ok'],
        ]);
    }
}
