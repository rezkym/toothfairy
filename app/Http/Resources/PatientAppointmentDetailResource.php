<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class PatientAppointmentDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;
        $pastCutoff = $this->status === AppointmentStatus::Registered && $this->isPastSelfCancellationCutoff();
        $hasPendingReschedule = Appointment::query()->where('rescheduled_from_appointment_id', $this->id)
            ->where('status', AppointmentStatus::PendingApproval)->exists();

        return [
            'id' => $this->id, 'reference_number' => $this->reference_number,
            'patient_name' => $this->patient->name,
            'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name,
            'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'status' => $this->status->value, 'status_label' => $this->status->label(),
            'queue_number' => $this->queue_number,
            'rejection_reason' => $this->rejection_reason, 'cancellation_reason' => $this->cancellation_reason,
            // D-138: aturan sama dengan CancelAppointment/RescheduleAppointment (D-130/D-131, DL-45).
            'can_cancel' => match ($this->status) {
                AppointmentStatus::PendingApproval => ! ClinicClock::isSessionFinished($session->ends_at),
                AppointmentStatus::Registered => ! $pastCutoff,
                default => false,
            },
            'can_reschedule' => $this->status === AppointmentStatus::Registered && ! $pastCutoff && ! $hasPendingReschedule,
            'cancellation_cutoff_passed' => $pastCutoff,
            'has_pending_reschedule' => $hasPendingReschedule && ! $this->status->suppressesPendingRescheduleNotice(),
        ];
    }

    private function isPastSelfCancellationCutoff(): bool
    {
        $minutes = (int) config('clinic.self_cancellation_cutoff_minutes');

        return now('UTC')->greaterThan($this->session->starts_at->subMinutes($minutes));
    }
}
