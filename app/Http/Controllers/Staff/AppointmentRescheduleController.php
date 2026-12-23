<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Appointments\RescheduleAppointment;
use App\Exceptions\AppointmentCapacityExceeded;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\RescheduleAppointmentRequest;
use App\Http\Resources\WalkInAlternativeSessionResource;
use App\Http\Resources\WalkInBookingResource;
use App\Models\Appointment;
use App\Support\ClinicClock;
use App\Support\WhatsappSendChoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** D-131: petugas memindahkan jadwal; respons memakai bentuk walk-in D-128 agar halaman walk-in mode ubah jadwal dapat menampilkan sheet. */
class AppointmentRescheduleController extends Controller
{
    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment, RescheduleAppointment $rescheduleAppointment): RedirectResponse|JsonResponse
    {
        try {
            $replacement = $rescheduleAppointment->handle($appointment, $request->user(), $request->appointmentSession(), byStaff: true, reason: $request->validated('reason'), whatsapp: WhatsappSendChoice::fromRequest($request));
        } catch (AppointmentCapacityExceeded $exception) {
            return $this->capacityExceeded($request, $exception);
        }

        $replacement->load(['patient', 'session.doctor', 'session.branch',
            'session.appointments' => fn ($query) => $query->whereNotNull('queue_number')->with('patient')->orderBy('sort_order')->orderBy('id')]);
        $replacement->session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)]);
        $booking = (new WalkInBookingResource($replacement, false))->resolve($request);
        if ($request->expectsJson()) {
            return response()->json(['booking' => $booking], 201);
        }
        Inertia::flash('walkInBooking', $booking);
        $session = $replacement->session;

        return to_route('staff.walk-in.create', [
            'branch_id' => $session->branch_id, 'doctor_id' => $session->doctor_id,
            'date' => ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString(),
            'patient_id' => $replacement->patient_id, 'reschedule_appointment_id' => $appointment->id,
        ]);
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }

    private function capacityExceeded(RescheduleAppointmentRequest $request, AppointmentCapacityExceeded $exception): RedirectResponse|JsonResponse
    {
        $exception->alternativeSessions->load(['doctor', 'branch']);
        $alternatives = WalkInAlternativeSessionResource::collection($exception->alternativeSessions)->resolve($request);
        if ($request->expectsJson()) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors(), 'alternativeSessions' => $alternatives], 422);
        }
        Inertia::flash('walkInAlternatives', $alternatives);

        return back()->withErrors($exception->errors())->withInput($request->safe()->all());
    }
}
