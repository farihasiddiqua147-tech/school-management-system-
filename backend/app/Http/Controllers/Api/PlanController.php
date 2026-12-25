<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['country_code' => ['sometimes', 'string', 'size:2']]);
        $country = strtoupper($filters['country_code'] ?? 'BD');
        $plans = Plan::where('is_active', true)->orderBy('monthly_price')->get();
        $settings = PlatformSetting::first();
        $vatRate = $settings?->vatRateFor($country) ?? 0;
        $data = $plans->map(function (Plan $plan) use ($country, $vatRate): array {
            $price = $plan->priceFor($country);
            $vatAmount = round($price['monthly_price'] * $vatRate / 100, 2);
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'monthly_price' => number_format($price['monthly_price'], 2, '.', ''),
                'vat_rate' => $vatRate,
                'vat_amount' => number_format($vatAmount, 2, '.', ''),
                'total_amount' => number_format($price['monthly_price'] + $vatAmount, 2, '.', ''),
                'currency' => $price['currency'],
                'student_limit' => $plan->student_limit,
                'features' => $plan->features,
                'country_code' => $country,
            ];
        });
        return response()->json(['data' => $data]);
    }
}
