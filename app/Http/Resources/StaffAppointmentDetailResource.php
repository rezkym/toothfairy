<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Appointment */
class StaffAppointmentDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;
        $user = $request->user();
        $hasPendingReschedule = Appointment::query()->where('rescheduled_from_appointment_id', $this->id)
            ->where('status', AppointmentStatus::PendingApproval)->exists();

        return [
            'id' => $this->id, 'reference_number' => $this->reference_number,
            'source' => $this->source->value, 'source_label' => $this->source->label(),
            'status' => $this->status->value, 'status_label' => $this->status->label(),
            'queue_number' => $this->queue_number,
            'rejection_reason' => $this->rejection_reason, 'cancellation_reason' => $this->cancellation_reason,
            'patient_name' => $this->patient->name, 'medical_record_number' => $this->patient->medical_record_number,
            'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name,
            'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            // D-141: aturan sama dengan CancelAppointment (transisi ke Cancelled, D-130) dan RescheduleAppointment petugas (D-131);
            // D-266: Policy `rescheduleForStaff` menolak dokter.
            'can_cancel' => in_array(AppointmentStatus::Cancelled, $this->status->allowedTransitions(), true),
            'can_reschedule' => in_array($this->status, [AppointmentStatus::Registered, AppointmentStatus::Late], true) && ! $hasPendingReschedule
                && $user?->can('rescheduleForStaff', $this->resource) === true,
            'has_pending_reschedule' => $hasPendingReschedule && ! $this->status->suppressesPendingRescheduleNotice(),
            // OQ-25: pintasan hanya bila kunjungan sudah ada dan Policy mengizinkan; null bila tidak berhak.
            'visit_url' => $this->visit !== null && $user?->can('view', $this->visit) ? route('staff.visits.show', $this->visit, absolute: false) : null,
            'patient_url' => $user?->can('viewForStaff', $this->patient) ? route('staff.patients.show', $this->patient, absolute: false) : null,
        ];
    }
}
