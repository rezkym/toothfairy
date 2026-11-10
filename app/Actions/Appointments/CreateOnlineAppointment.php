<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOnlineAppointment
{
    public function __construct(
        private readonly GenerateAppointmentReference $generateAppointmentReference,
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
    ) {}

    public function handle(User $owner, Patient $patient, AppointmentSession $session): Appointment
    {
        return DB::transaction(function () use ($owner, $patient, $session): Appointment {
            $currentSession = AppointmentSession::query()->with('branch')->lockForUpdate()->whereKey($session->id)->firstOrFail();
            $currentPatient = Patient::query()->whereKey($patient->id)->firstOrFail();
            if (! $owner->ownsPatient($currentPatient)) {
                throw ValidationException::withMessages(['patient_id' => __('appointments.patient_unavailable')]);
            }

            $this->ensureSessionAvailable($currentPatient, $currentSession);

            $appointment = $currentSession->appointments()->create([
                'patient_id' => $currentPatient->id,
                'created_by_user_id' => $owner->id,
                'reference_number' => $this->generateAppointmentReference->handle($currentSession),
                'source' => AppointmentSource::Online,
                'status' => AppointmentStatus::PendingApproval,
            ]);
            $this->recordAppointmentEvent->statusChanged($appointment, from: null, actor: $owner);
            $currentSession->increment('queue_version');

            return $appointment;
        });
    }

    private function ensureSessionAvailable(Patient $patient, AppointmentSession $session): void
    {
        if ($session->state !== SessionState::Open || ClinicClock::isSessionFinished($session->ends_at)) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
        }

        $this->ensureWithinBookingHorizon($session);

        $existingAppointment = $session->appointments()->consumingCapacity()->where('patient_id', $patient->id)->first();
        if ($existingAppointment !== null) {
            throw ValidationException::withMessages(['patient_id' => __('appointments.duplicate', [
                'name' => $patient->name,
                'status' => $existingAppointment->status->label(),
            ])]);
        }

        if ($session->appointments()->consumingCapacity()->count() >= $session->capacity) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.capacity_full')]);
        }
    }

    private function ensureWithinBookingHorizon(AppointmentSession $session): void
    {
        $months = (int) config('clinic.booking_horizon_months');
        $timezone = $session->branch->timezone;
        $lastDate = ClinicClock::toBranchTimezone(now('UTC'), $timezone)->startOfDay()->addMonthsNoOverflow($months);
        $sessionDate = ClinicClock::toBranchTimezone($session->starts_at, $timezone)->startOfDay();

        // D-116: seluruh tanggal terakhir yang ditampilkan pemilih sesi tetap dapat dipesan.
        if ($sessionDate->greaterThan($lastDate)) {
            throw ValidationException::withMessages(['appointment_session_id' => __('appointments.beyond_horizon', ['months' => $months])]);
        }
    }
}
