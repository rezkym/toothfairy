<?php

use App\Http\Middleware\EnsureAssignmentOnboardingIsComplete;
use App\Http\Middleware\EnsureConsentIsCurrent;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        $middleware->web(append: [
            EnsurePasswordIsChanged::class,
            EnsureConsentIsCurrent::class,
            EnsureAssignmentOnboardingIsComplete::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->appendToPriorityList(AuthenticatesRequests::class, EnsurePasswordIsChanged::class);
        $middleware->appendToPriorityList(EnsurePasswordIsChanged::class, EnsureConsentIsCurrent::class);
        $middleware->appendToPriorityList(EnsureConsentIsCurrent::class, EnsureAssignmentOnboardingIsComplete::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
