<?php

use App\Http\Middleware\EnsureMobileAccount;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MobileDataSyncMiddleware;
use App\Http\Middleware\MobileServerModeMiddleware;
use App\Http\Middleware\MobileServerSurfaceMiddleware;
use App\Http\Middleware\RememberBillingMonth;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(MobileServerSurfaceMiddleware::class);
        $middleware->alias([
            'mobile.account' => EnsureMobileAccount::class,
        ]);
        $middleware->web(append: [
            RememberBillingMonth::class,
            HandleInertiaRequests::class,
            MobileServerModeMiddleware::class,
            MobileDataSyncMiddleware::class,
        ]);
        $middleware->api(append: [MobileServerModeMiddleware::class]);

        if ((bool) env('MOBILE_SERVER_MODE', false)) {
            $middleware->trustProxies(at: '*');
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
