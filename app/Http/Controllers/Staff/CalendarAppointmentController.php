<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CalendarAppointmentDetailResource;
use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarAppointmentController extends Controller
{
    /** Detail pendaftaran untuk panel kalender asisten (D-310, D-311); izin `viewForStaff` dipasang di route. */
    public function show(Request $request, Appointment $appointment): JsonResponse
    {
        $appointment->loadMissing(['patient', 'visit', 'session.doctor', 'session.branch']);
        // D-323: jadwal lama hanya untuk permintaan ubah jadwal yang menunggu persetujuan (eager, tanpa N+1).
        if ($appointment->status === AppointmentStatus::PendingApproval && $appointment->rescheduled_from_appointment_id !== null) {
            $appointment->loadMissing(['rescheduledFromAppointment.session.doctor', 'rescheduledFromAppointment.session.branch']);
        }

        return (new CalendarAppointmentDetailResource($appointment))->response($request);
    }
}
