<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\ApproveAppointment;
use App\Actions\Appointments\RejectAppointment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ApproveAppointmentRequest;
use App\Http\Requests\Staff\RejectAppointmentRequest;
use App\Models\Appointment;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AppointmentApprovalController extends Controller
{
    public function approve(ApproveAppointmentRequest $request, Appointment $appointment, ApproveAppointment $approveAppointment): RedirectResponse
    {
        $approved = $approveAppointment->handle($appointment, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.approved', [
            'name' => $approved->patient->name, 'number' => $approved->queue_number,
        ])]);

        return back();
    }

    public function reject(RejectAppointmentRequest $request, Appointment $appointment, RejectAppointment $rejectAppointment): RedirectResponse
    {
        $rejected = $rejectAppointment->handle($appointment, $request->user(), $request->validated('rejection_reason'));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('appointments.rejected', ['name' => $rejected->patient->name])]);

        return back();
    }
}
