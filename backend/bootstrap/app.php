<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePlatformAvailable;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands([App\Console\Commands\ImportLegacyJson::class, App\Console\Commands\ReconcileLegacyImport::class])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up'
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['account.active' => EnsureAccountActive::class]);
        $middleware->web(append: [EnsurePlatformAvailable::class]);
        $middleware->api(append: [EnsurePlatformAvailable::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {})
    ->create();
