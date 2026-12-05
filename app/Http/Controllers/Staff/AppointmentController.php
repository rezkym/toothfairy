<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentEventType;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffAppointmentDetailResource;
use App\Http\Resources\StaffAppointmentEventResource;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    /** Detail pendaftaran untuk petugas (D-141); izin lewat Policy `viewForStaff` di route. */
    public function show(Request $request, Appointment $appointment): Response
    {
        $appointment->load(['patient', 'visit', 'session.doctor', 'session.branch']);
        $events = $appointment->events()->where('event_type', AppointmentEventType::StatusChanged)
            ->orderBy('occurred_at')->orderBy('id')->get();

        return Inertia::render('staff/appointments/show', [
            'appointment' => (new StaffAppointmentDetailResource($appointment))->resolve($request),
            'events' => StaffAppointmentEventResource::collection($events)->resolve($request),
        ]);
    }
}
