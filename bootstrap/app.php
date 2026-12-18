<?php

use App\Http\Middleware\EnsureLoginEmailAllowed;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\OpenOAuthApprovalAsFullPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToPriorityList([ThrottleRequests::class, ThrottleRequestsWithRedis::class], EnsureLoginEmailAllowed::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Highlight anchors must keep their exact whitespace to match the saved text.
        $middleware->trimStrings(except: ['quote', 'prefix', 'suffix']);

        $middleware->web(append: [
            HandleAppearance::class,
            OpenOAuthApprovalAsFullPage::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
