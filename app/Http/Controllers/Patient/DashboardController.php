<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PatientDashboardAppointmentResource;
use App\Http\Resources\PatientFollowUpResource;
use App\Models\Appointment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Beranda pasien (D-136): semua pendaftaran mendatang seluruh anggota keluarga akun, tanpa batas jumlah [D-36].
     * `nextFollowUp` = kontrol berikutnya (D-189), lihat `PatientFollowUpResource::nextFor`.
     * Mendatang = status aktif (bukan batal/ditolak/selesai/tidak hadir) dan sesi belum selesai.
     */
    public function index(Request $request): Response
    {
        $upcoming = Appointment::query()->consumingCapacity()
            ->whereNotIn('status', [AppointmentStatus::Completed, AppointmentStatus::NoShow])
            ->whereHas('patient', fn (Builder $patients) => $patients->where('account_user_id', $request->user()->id))
            ->whereHas('session', fn (Builder $sessions) => $sessions->where('ends_at', '>', now('UTC')))
            ->with(['patient', 'session.doctor', 'session.branch'])
            ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id')
            ->orderBy('appointment_sessions.starts_at')->orderBy('appointments.id')
            ->get('appointments.*');

        return Inertia::render('patient/dashboard', [
            'upcomingAppointments' => PatientDashboardAppointmentResource::collection($upcoming)->resolve($request),
            'nextFollowUp' => PatientFollowUpResource::nextFor($request->user(), $request),
        ]);
    }
}
