<?php

namespace App\Http\Controllers\Staff;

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

        return (new CalendarAppointmentDetailResource($appointment))->response($request);
    }
}
