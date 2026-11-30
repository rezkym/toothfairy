<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * Detail pendaftaran untuk panel kalender asisten (D-311): datar, whitelist tanpa NIK/HP/e-mail/alamat/tanggal lahir (D-128, D-132).
 *
 * @mixin Appointment
 */
class CalendarAppointmentDetailResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->session;
        $user = $request->user();
        $visit = $this->visit;
        // Kunjungan menyalin dokter dan cabang dari sesi (D-147): memakai relasi yang sudah dimuat Policy route, tanpa query tambahan.
        $visit?->setRelation('doctor', $session->doctor)->setRelation('branch', $session->branch);
        // OQ-25: satu pemeriksaan `VisitPolicy::view` untuk `visit_url` dan wizard.
        $canViewVisit = $visit !== null && $user?->can('view', $visit) === true;

        return [
            'id' => $this->id, 'reference_number' => $this->reference_number,
            'source' => $this->source->value, 'source_label' => $this->source->label(),
            'status' => $this->status->value, 'status_label' => $this->status->label(),
            'queue_number' => $this->queue_number,
            'rejection_reason' => $this->rejection_reason, 'cancellation_reason' => $this->cancellation_reason,
            'patient_name' => $this->patient->name, 'medical_record_number' => $this->patient->medical_record_number,
            'session_id' => $session->id,
            'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name,
            'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'visit_id' => $visit?->id,
            // OQ-25: hanya bila kunjungan ada dan VisitPolicy::view mengizinkan; D-132: patient_url mengikuti PatientPolicy::viewForStaff.
            'visit_url' => $canViewVisit ? route('staff.visits.show', $visit, absolute: false) : null,
            'patient_url' => $user?->can('viewForStaff', $this->patient) ? route('staff.patients.show', $this->patient, absolute: false) : null,
            'actions' => $this->actions($request),
            'wizard' => (new CalendarWizardResource($visit, $canViewVisit))->resolve($request),
        ];
    }

    /**
     * Flag aksi (pola `QueueAppointmentResource`): tiap flag = aturan status DAN Policy-nya; Policy hanya dipanggil bila aturan
     * status lolos. `complete_reason` null bila `complete` true, selain itu satu kalimat dari server (D-312 U3 (3)).
     *
     * @return array<string, bool|string|null>
     */
    private function actions(Request $request): array
    {
        $user = $request->user();
        $status = $this->status;
        $allowedBy = fn (bool $rule, string $ability): bool => $rule && $user->can($ability, $this->resource);
        $complete = $allowedBy($status === AppointmentStatus::InService, 'complete');
        // Satu pemeriksaan "ada pasien in_service di sesi ini", hanya bila status waiting.
        $someoneInService = $status === AppointmentStatus::Waiting && Appointment::query()
            ->where('appointment_session_id', $this->appointment_session_id)->where('status', AppointmentStatus::InService)->exists();

        return [
            'check_in' => $allowedBy(in_array($status, [AppointmentStatus::Registered, AppointmentStatus::Late], true), 'checkIn'),
            'call' => $allowedBy($status === AppointmentStatus::Waiting && ! $someoneInService, 'startService'),
            'complete' => $complete,
            'complete_reason' => $complete ? null : Lang::string('queue.calendar.complete_reason.'.$this->completeReasonKey()),
            'mark_no_show' => $allowedBy(in_array(AppointmentStatus::NoShow, $status->allowedTransitions(), true), 'markNoShow'),
            'restore' => $allowedBy(in_array($status, [AppointmentStatus::Late, AppointmentStatus::NoShow], true), 'restore'),
            'cancel' => $allowedBy(in_array(AppointmentStatus::Cancelled, $status->allowedTransitions(), true), 'cancelForStaff'),
        ];
    }

    /** Kunci `queue.calendar.complete_reason.*` (03 §2.2): `in_service` yang sampai sini berarti Policy menolak. */
    private function completeReasonKey(): string
    {
        return match ($this->status) {
            AppointmentStatus::InService => 'forbidden',
            AppointmentStatus::Waiting => 'waiting',
            AppointmentStatus::Registered, AppointmentStatus::Late => 'not_checked_in',
            AppointmentStatus::Completed => 'completed',
            AppointmentStatus::NoShow => 'no_show',
            AppointmentStatus::PendingApproval => 'pending_approval',
            AppointmentStatus::Rejected => 'rejected',
            AppointmentStatus::Cancelled => 'cancelled',
        };
    }
}
