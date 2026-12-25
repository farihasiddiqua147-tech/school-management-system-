<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordResetPageController extends Controller
{
    public function __invoke(Request $request, string $token): View
    {
        return view('password-reset', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }
}
