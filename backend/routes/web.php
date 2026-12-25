<?php
use Illuminate\Support\Facades\Route;
Route::get('/', fn () => response()->json(['name'=>config('app.name'),'service'=>'School Management SaaS API','status'=>'ready','api'=>'/api']));
Route::view('/super-admin-dashboard','super-admin');
