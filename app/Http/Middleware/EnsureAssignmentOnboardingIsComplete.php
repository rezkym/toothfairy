<?php

namespace App\Http\Middleware;

use App\Enums\AssignmentStatus;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureAssignmentOnboardingIsComplete
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasRole('assistant') || $user->hasAnyRole(['doctor', 'superadmin'])) {
            return $next($request);
        }

        if ($request->routeIs('staff.onboarding.index', 'staff.onboarding.show', 'staff.onboarding.complete',
            'staff.assistant-invites.accept', 'temporary-password.edit', 'temporary-password.update', 'consent.edit', 'consent.store', 'logout')) {
            return $next($request);
        }

        $assignments = DoctorAssistantAssignment::query()->where('assistant_user_id', $user->id);
        $pending = (clone $assignments)->where('status', AssignmentStatus::PendingConfiguration)->orderBy('id')->first();
        if ($pending === null && (clone $assignments)->where('status', AssignmentStatus::Active)->exists()) {
            return $next($request);
        }

        abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), Response::HTTP_FORBIDDEN);

        // Gerbang ini berjalan sebelum middleware Inertia yang biasanya meneruskan flash saat redirect.
        if ($flash = Inertia::getFlashed($request)) {
            Inertia::flash($flash);
        }

        return $pending === null ? to_route('staff.onboarding.index') : to_route('staff.onboarding.show', $pending);
    }
}
