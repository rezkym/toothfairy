<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Patient\DashboardController as PatientDashboardController;
use App\Http\Resources\DashboardPendingApprovalsResource;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Pintu `/dashboard` (route `dashboard`, D-123, D-136): user berizin appointments.manage dialihkan ke
     * `staff.dashboard`; user yang boleh mendaftar sebagai pasien (Gate `create` Appointment) menerima Beranda pasien
     * (`Patient\DashboardController::index`); lainnya tetap halaman kit `dashboard`.
     */
    public function entry(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->can('viewAny', Appointment::class)) {
            return redirect()->route('staff.dashboard');
        }

        if ($user->can('create', Appointment::class)) {
            return app(PatientDashboardController::class)->index($request);
        }

        return Inertia::render('dashboard');
    }

    public function index(Request $request): Response
    {
        $count = Appointment::query()->operableBy($request->user())
            ->where('status', AppointmentStatus::PendingApproval)->prioritySessions()->count();

        return Inertia::render('staff/dashboard', DashboardPendingApprovalsResource::make($count)->resolve($request));
    }
}
