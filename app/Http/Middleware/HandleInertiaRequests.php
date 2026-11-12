<?php

namespace App\Http\Middleware;

use App\Enums\AppointmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\DelegationRequestStatus;
use App\Http\Resources\NotificationResource;
use App\Http\Resources\PendingApprovalsCountResource;
use App\Http\Resources\PendingDelegationRequestsCountResource;
use App\Http\Resources\PendingMedicalChangeRequestsCountResource;
use App\Http\Resources\UserResource;
use App\Models\Appointment;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'clinicTimezone' => config('clinic.timezone'),
            'notifications' => Inertia::optional(fn (): array => $user
                ? NotificationResource::collection($user->notifications()->orderByDesc('id')
                    ->limit(config('clinic.notification_panel_limit'))->get())->resolve($request) : []),
            'pendingApprovalsCount' => fn (): int => PendingApprovalsCountResource::make(
                $user && $user->can('appointments.manage')
                    ? Appointment::query()->operableBy($user)->where('status', AppointmentStatus::PendingApproval)->count() : 0
            )->resolve($request)['pendingApprovalsCount'],
            'pendingDelegationRequestsCount' => fn (): int => PendingDelegationRequestsCountResource::make(
                $user && $user->can('create', MedicalEditDelegation::class)
                    ? MedicalEditDelegationRequest::query()->where('doctor_id', $user->doctor()->sole()->id)
                        ->where('status', DelegationRequestStatus::Pending)->count() : 0
            )->resolve($request)['pendingDelegationRequestsCount'],
            'pendingMedicalChangeRequestsCount' => fn (): int => PendingMedicalChangeRequestsCountResource::make(
                $user && $user->can('reviewAny', MedicalChangeRequest::class)
                    ? MedicalChangeRequest::query()->visibleTo($user)->where('status', ChangeRequestStatus::Pending)->count() : 0
            )->resolve($request)['pendingMedicalChangeRequestsCount'],
            'auth' => [
                'user' => fn (): ?array => $user ? UserResource::make($user->loadMissing([
                    'roles.permissions', 'permissions',
                ]))->resolve($request) : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
