<?php

namespace App\Http\Middleware;

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureConsentIsCurrent
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $request->routeIs('consent.edit', 'consent.store', 'temporary-password.edit', 'temporary-password.update', 'logout')) {
            return $next($request);
        }

        $consentText = ConsentText::query()
            ->where('consent_type', ConsentType::PrivacyNotice)
            ->where('is_active', true)->firstOrFail();

        if (Consent::query()->where('user_id', $user->id)->where('consent_text_id', $consentText->id)->exists()) {
            return $next($request);
        }

        return to_route('consent.edit');
    }
}
