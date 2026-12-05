<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Patient\DashboardController as PatientDashboardController;
use App\Http\Requests\Staff\AssistantCalendarRequest;
use App\Http\Resources\AssistantCalendarResource;
use App\Http\Resources\StaffDashboardResource;
use App\Models\Appointment;
use App\Models\User;
use App\Support\AssistantCalendarData;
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
     * (`Patient\DashboardController::index`); lainnya halaman keterangan `dashboard` (OQ-28, D-241 butir 1): Admin tanpa cabang,
     * akun tanpa role, atau akun berperan tanpa izin halaman. Admin dengan cabang lolos `viewAny` (lingkup cabangnya).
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

        $reason = $this->noAccessReason($user);

        return Inertia::render('dashboard', [
            'reason' => $reason,
            'title' => trans("dashboard.{$reason}.title"),
            'message' => trans("dashboard.{$reason}.message"),
        ]);
    }

    /** OQ-28: alasan akun tidak punya halaman pertama; `isAdminWithoutBranch` lebih dulu (Gate::before menolak semua izinnya, D-244). */
    private function noAccessReason(User $user): string
    {
        return match (true) {
            $user->isAdminWithoutBranch() => 'no_branch',
            $user->roles->isEmpty() => 'no_role',
            default => 'no_access',
        };
    }

    public function index(Request $request, StaffDashboardData $dashboardData): Response
    {
        // D-307: asisten murni memakai kalender; selain itu (termasuk akun ganda) perilaku lama persis, query kalender diabaikan.
        if ($request->user()->usesAssistantCalendar()) {
            return $this->assistantCalendar($request);
        }

        return Inertia::render('staff/dashboard', (new StaffDashboardResource($dashboardData->build($request->user())))->resolve($request));
    }

    /** Query dibaca dan divalidasi hanya di varian ini (`AssistantCalendarRequest`, D-311); data dari `AssistantCalendarData`. */
    private function assistantCalendar(Request $request): Response
    {
        // Diresolve di sini (bukan diinjeksi di signature `index`) agar varian lama tidak memvalidasi query kalender.
        $calendarData = app(AssistantCalendarData::class)->build($request->user(), app(AssistantCalendarRequest::class));

        return Inertia::render('staff/assistant-dashboard', (new AssistantCalendarResource($calendarData))->resolve($request));
    }
}
