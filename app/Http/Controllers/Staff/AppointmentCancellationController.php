<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\CancelAppointment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\CancelAppointmentRequest;
use App\Models\Appointment;
use App\Support\WhatsappSendChoice;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AppointmentCancellationController extends Controller
{
    public function cancel(CancelAppointmentRequest $request, Appointment $appointment, CancelAppointment $cancelAppointment): RedirectResponse
    {
        $cancelled = $cancelAppointment->handle($appointment, $request->user(), [
            'by_staff' => true, 'cancellation_reason' => $request->validated('cancellation_reason'),
        ], WhatsappSendChoice::fromRequest($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.cancelled', ['name' => $cancelled->patient->name])]);

        return back();
    }
}
