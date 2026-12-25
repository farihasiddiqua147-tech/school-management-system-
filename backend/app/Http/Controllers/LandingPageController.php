<?php

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use Illuminate\View\View;
use Throwable;

class LandingPageController extends Controller
{
    public function __invoke(): View
    {
        try {
            $settings = PlatformSetting::first();
        } catch (Throwable $error) {
            $settings = null;
        }
        return view('welcome', ['platformSettings' => $settings]);
    }
}
