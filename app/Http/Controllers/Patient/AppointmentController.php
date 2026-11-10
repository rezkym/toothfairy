<?php

namespace App\Http\Controllers\Patient;

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\StoreOnlineAppointmentRequest;
use App\Http\Resources\BookingSummaryResource;
use App\Models\Appointment;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    public function store(StoreOnlineAppointmentRequest $request, CreateOnlineAppointment $createOnlineAppointment): RedirectResponse
    {
        $appointment = $createOnlineAppointment->handle($request->user(), $request->patient(), $request->appointmentSession());
        $appointment->load(['patient', 'session.doctor', 'session.branch']);
        $session = $appointment->session;
        $session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)]);

        Inertia::flash('booking', (new BookingSummaryResource($appointment))->resolve($request));

        return to_route('patient.booking.create', [
            'branch_id' => $session->branch_id, 'doctor_id' => $session->doctor_id,
            'date' => ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString(),
        ]);
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
