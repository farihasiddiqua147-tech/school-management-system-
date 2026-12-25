<?php

use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\PasswordResetPageController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingPageController::class);
Route::get('/register-school', LandingPageController::class);
Route::view('/school-portal', 'school-portal');
Route::view('/subscription', 'subscription-portal');
Route::view('/super-admin-dashboard', 'super-admin');

Route::view('/password/forgot', 'password-forgot')->name('password.request');
Route::get('/password/reset/{token}', PasswordResetPageController::class)->name('password.reset');
