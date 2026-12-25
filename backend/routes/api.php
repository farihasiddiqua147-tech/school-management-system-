<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\StudentController;
use Illuminate\Support\Facades\Route;
Route::get('/health', fn () => response()->json(['ok'=>true,'service'=>'school-saas-api']));
Route::get('/plans',[PlanController::class,'index']);
Route::post('/register-school',[AuthController::class,'registerSchool'])->middleware('throttle:5,1');
Route::post('/login',[AuthController::class,'login'])->middleware('throttle:10,1');
Route::middleware('auth:sanctum')->group(function (): void {
 Route::post('/logout',[AuthController::class,'logout']); Route::get('/me',[AuthController::class,'me']);
 Route::get('/students',[StudentController::class,'index']); Route::post('/students',[StudentController::class,'store']);
});
