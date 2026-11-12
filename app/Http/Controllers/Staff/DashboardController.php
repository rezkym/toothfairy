<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Patient\DashboardController as PatientDashboardController;
use App\Http\Resources\StaffDashboardResource;
use App\Models\Appointment;
use App\Support\StaffDashboardData;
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

    public function index(Request $request, StaffDashboardData $dashboardData): Response
    {
        return Inertia::render('staff/dashboard', (new StaffDashboardResource($dashboardData->build($request->user())))->resolve($request));
    }
}
