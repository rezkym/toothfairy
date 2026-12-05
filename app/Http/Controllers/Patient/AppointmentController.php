<?php

namespace App\Http\Controllers\Patient;

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateOnlineAppointment;
use App\Actions\Appointments\RescheduleAppointment;
use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\CancelAppointmentRequest;
use App\Http\Requests\Patient\RescheduleAppointmentRequest;
use App\Http\Requests\Patient\StoreOnlineAppointmentRequest;
use App\Http\Resources\BookingSummaryResource;
use App\Http\Resources\PatientAppointmentDetailResource;
use App\Http\Resources\PatientAppointmentEventResource;
use App\Models\Appointment;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function cancel(CancelAppointmentRequest $request, Appointment $appointment, CancelAppointment $cancelAppointment): RedirectResponse
    {
        $cancelled = $cancelAppointment->handle($appointment, $request->user(), ['by_staff' => false, 'cancellation_reason' => null]);
        $message = $cancelled->getPrevious()['status'] === AppointmentStatus::PendingApproval->value ? 'appointments.withdrawn' : 'appointments.cancelled';
        Inertia::flash('toast', ['type' => 'success', 'message' => trans($message, ['name' => $cancelled->patient->name])]);

        return back();
    }

    /** Detail pendaftaran milik akun pasien (D-138); izin lewat Policy `view` di route. */
    public function show(Request $request, Appointment $appointment): Response
    {
        $appointment->load(['patient', 'session.doctor', 'session.branch']);
        $events = $appointment->events()->where('event_type', AppointmentEventType::StatusChanged)
            ->orderBy('occurred_at')->orderBy('id')->get();

        return Inertia::render('patient/appointments/show', [
            'appointment' => (new PatientAppointmentDetailResource($appointment))->resolve($request),
            'events' => PatientAppointmentEventResource::collection($events)->resolve($request),
            'bookingRules' => ['self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes')],
        ]);
    }

    public function store(StoreOnlineAppointmentRequest $request, CreateOnlineAppointment $createOnlineAppointment): RedirectResponse
    {
        $appointment = $createOnlineAppointment->handle($request->user(), $request->patient(), $request->appointmentSession());

        return $this->redirectWithBookingSummary($request, $appointment);
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment, RescheduleAppointment $rescheduleAppointment): RedirectResponse
    {
        $replacement = $rescheduleAppointment->handle($appointment, $request->user(), $request->appointmentSession(), byStaff: false);

        // D-131: tetap di mode ubah jadwal agar sheet sukses berjudul "Permintaan ubah jadwal terkirim".
        return $this->redirectWithBookingSummary($request, $replacement, ['reschedule_appointment_id' => $appointment->id]);
    }

    /** @param array<string, int> $query */
    private function redirectWithBookingSummary(Request $request, Appointment $appointment, array $query = []): RedirectResponse
    {
        $appointment->load(['patient', 'session.doctor', 'session.branch']);
        $session = $appointment->session;
        $session->loadCount(['appointments as filled_capacity' => $this->filterConsumingCapacity(...)]);

        Inertia::flash('booking', (new BookingSummaryResource($appointment))->resolve($request));

        return to_route('patient.booking.create', [
            'branch_id' => $session->branch_id, 'doctor_id' => $session->doctor_id,
            'date' => ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString(),
            ...$query,
        ]);
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
