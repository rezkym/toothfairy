<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardPendingApprovalsResource;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Pintu `/dashboard` (route `dashboard`, D-123): user berizin appointments.manage dialihkan ke `staff.dashboard`;
     * lainnya tetap menerima halaman kit `dashboard` sampai `patient/dashboard` (T4.9-01).
     */
    public function entry(Request $request): Response|RedirectResponse
    {
        if ($request->user()->can('viewAny', Appointment::class)) {
            return redirect()->route('staff.dashboard');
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
