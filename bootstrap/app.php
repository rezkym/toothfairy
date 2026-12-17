<?php

use App\Http\Middleware\EnsureAssignmentOnboardingIsComplete;
use App\Http\Middleware\EnsureConsentIsCurrent;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetSecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/internal.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Respons 503 dapat dikembalikan sebelum middleware lain berjalan.
        $middleware->prepend(SetSecurityHeaders::class);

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

        // OQ-35, D-239: halaman galat Inertia berbahasa Indonesia untuk 403/404/419/500/503 pada permintaan halaman [D-251 butir 2].
        // Permintaan JSON, status lain (405, ...), dan exception tak tertangani saat APP_DEBUG=true (halaman debug) tidak berubah.
        // Hanya kode status, judul, dan kalimat dari lang/id/errors.php yang dikirim: tanpa pesan exception, model, atau id.
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            $status = $response->statusCode();

            if (! in_array($status, [403, 404, 419, 500, 503], true) || $response->response instanceof JsonResponse) {
                return null;
            }

            if (config('app.debug') && ! $response->exception instanceof HttpExceptionInterface) {
                return null;
            }

            return $response->render('errors/show', [
                'status' => $status,
                'title' => trans("errors.{$status}.title"),
                'message' => trans("errors.{$status}.message"),
            ])->withSharedData();
        });
    })->create();
