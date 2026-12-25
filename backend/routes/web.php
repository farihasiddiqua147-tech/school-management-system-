<?php

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Route;

$landing = static function () {
    try {
        $settings = PlatformSetting::first();
    } catch (\Throwable $error) {
        $settings = null;
    }
    return view('welcome', ['platformSettings' => $settings]);
};

Route::get('/', $landing);
Route::get('/register-school', $landing);
Route::view('/school-portal', 'school-portal');
Route::view('/subscription', 'subscription-portal');
Route::view('/super-admin-dashboard', 'super-admin');
