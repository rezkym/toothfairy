<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permintaan polling (02-architecture.md §Alur request, butir 5) memakai sesi web tetapi tidak "memakai" flash (galat 422, toast) milik redirect Inertia yang
 * GET-nya belum tiba [D-166]. `reflash()` sebelum `$next` agar berlaku juga untuk 403/404/429.
 */
class KeepFlashDataOnPolling
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $request->session()->reflash();

        return $next($request);
    }
}
