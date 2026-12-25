<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');
Route::view('/register-school', 'welcome');
Route::view('/school-portal', 'school-portal');
Route::view('/subscription', 'subscription-portal');
Route::view('/super-admin-dashboard', 'super-admin');
