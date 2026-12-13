<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SetSecurityHeaders
{
    private const string TRANSPORT_SECURITY = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Content-Security-Policy-Report-Only', $this->contentSecurityPolicy($request));
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', self::TRANSPORT_SECURITY);
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        // Hanya halaman HTML bawaan Laravel yang memuat Tailwind dan Figtree dari luar.
        if ($request->route()?->getControllerClass() === HealthCheck::class && ! $request->expectsJson()) {
            return "default-src 'self'; script-src https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4; "
                ."style-src 'unsafe-inline' https://fonts.bunny.net; font-src https://fonts.bunny.net";
        }

        $directives = [
            'default-src' => ["'self'"],
            'img-src' => ["'self'", 'data:'],
            'style-src' => ["'self'", "'unsafe-inline'"],
        ];

        $server = app()->isLocal() ? Vite::devServerUrl() : null;
        if ($server !== null) {
            // React Refresh menyisipkan modul sebaris dan Vite memakai WebSocket untuk HMR.
            $socket = Str::replaceStart('http', 'ws', $server);

            $directives['style-src'][] = $server;
            $directives['script-src'] = ["'self'", "'unsafe-inline'", $server];
            $directives['font-src'] = ["'self'", $server];
            $directives['connect-src'] = ["'self'", $server, $socket];
        }

        return collect($directives)
            ->map(fn (array $sources, string $directive): string => $directive.' '.implode(' ', $sources))
            ->implode('; ');
    }
}
