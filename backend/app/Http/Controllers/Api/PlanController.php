<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
class PlanController extends Controller {
 public function index(): JsonResponse { return response()->json(['data'=>Plan::where('is_active',true)->orderBy('monthly_price')->get(['id','name','code','monthly_price','currency','student_limit','features'])]); }
}
