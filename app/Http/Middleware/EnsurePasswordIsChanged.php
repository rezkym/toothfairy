<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! $user->must_change_password) {
            return $request->routeIs('temporary-password.edit') ? to_route('dashboard') : $next($request);
        }

        // Nama persetujuan disiapkan untuk MT-T1.7-02; tidak memakai wildcard.
        if ($request->routeIs('temporary-password.edit', 'temporary-password.update', 'consent.edit', 'consent.store', 'logout')) {
            return $next($request);
        }

        return to_route('temporary-password.edit');
    }
}
