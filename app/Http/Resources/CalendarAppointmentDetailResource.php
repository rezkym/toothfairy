<?php

namespace App\Http\Resources;

use App\Actions\Appointments\RescheduleAppointment;
use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Actions\Queue\ReorderQueue;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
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
            'session_delay_minutes' => $session->currentDelayMinutes(now('UTC')),
            'session_past_hours_unserved_count' => $session->pastHoursUnservedCount(now('UTC'), fn (): int => $session->appointments()->whereIn('status', EnsureSessionAllowsQueueAction::REMAINING_STATUSES)->count()),
            'visit_id' => $visit?->id,
            // OQ-25: hanya bila kunjungan ada dan VisitPolicy::view mengizinkan; D-132: patient_url mengikuti PatientPolicy::viewForStaff.
            'visit_url' => $canViewVisit ? route('staff.visits.show', $visit, absolute: false) : null,
            'patient_url' => $user?->can('viewForStaff', $this->patient) ? route('staff.patients.show', $this->patient, absolute: false) : null,
            'actions' => $this->actions($request),
            // Wizard adalah formulir ubah berisi data medis; pembaca semua rekam medis membukanya lewat halaman kunjungan, yang dicatat.
            'wizard' => (new CalendarWizardResource($visit, $canViewVisit && $user?->readsAllClinicalRecords() !== true))->resolve($request),
            'reschedule_from' => $this->rescheduleFrom(),
            // D-699: ada hanya untuk pasien tersisa setelah sesi lewat; teks kalimat kedua dialog Tandai Tidak Hadir.
            'no_show_notice' => $this->when(
                app(EnsureSessionAllowsQueueAction::class)->isRemainingAfterPassed($session, $this->status),
                fn (): string => Lang::string('queue.no_show_remaining_notice'),
            ),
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
        // Policy berbasis scope praktik dihitung paling banyak sekali per kelompok (keputusan orchestrator, batas query detail):
        // checkIn/startService/complete/markNoShow/restore (AppointmentPolicy) dan reorder (AppointmentSessionPolicy) semuanya
        // `operateQueue` pada sesi yang sama; cancelForStaff/approve/reject = `approve`; rescheduleForStaff = `approve` kecuali
        // dokter murni (D-266). Hasilnya sama dengan memanggil tiap Policy, tanpa query scope berulang.
        $memo = [];
        $policy = function (string $group) use (&$memo, $user): bool {
            return $memo[$group] ??= $group === 'queue' ? $user->can('reorder', $this->session) : $user->can('approve', $this->resource);
        };
        $groups = ['checkIn' => 'queue', 'startService' => 'queue', 'complete' => 'queue', 'markNoShow' => 'queue', 'restore' => 'queue',
            'reorder' => 'queue', 'cancelForStaff' => 'approve', 'approve' => 'approve', 'reject' => 'approve'];
        $allowedBy = fn (bool $rule, string $ability): bool => $rule && $policy($groups[$ability]);
        // D-636: hari sesi dan sesi Dibatalkan memakai predikat yang sama dengan penjaga di Action antrean (D-635), tanpa query tambahan.
        $guard = app(EnsureSessionAllowsQueueAction::class);
        $queueOpen = $guard->allowsQueueActions($this->session);
        $onQueueDay = $guard->allowsDayBoundAction($this->session);
        // D-536, D-561, D-696: pasien tersisa setelah sesi lewat hanya punya Tandai Tidak Hadir dan Pindah jadwal; urut ulang tidak ada setelah sesi lewat.
        $remaining = $guard->isRemainingAfterPassed($this->session, $status);
        $passed = $this->session->hasPassed(now('UTC'));
        $complete = $allowedBy($status === AppointmentStatus::InService && $queueOpen, 'complete');
        // Satu pemeriksaan "ada pasien in_service di sesi ini", hanya bila status waiting.
        $someoneInService = $status === AppointmentStatus::Waiting && Appointment::query()
            ->where('appointment_session_id', $this->appointment_session_id)->where('status', AppointmentStatus::InService)->exists();

        return [
            'check_in' => $allowedBy($onQueueDay && in_array($status, [AppointmentStatus::Registered, AppointmentStatus::Late], true), 'checkIn'),
            'call' => $allowedBy($onQueueDay && $status === AppointmentStatus::Waiting && ! $someoneInService, 'startService'),
            'complete' => $complete,
            'complete_reason' => $complete ? null : Lang::string('queue.calendar.complete_reason.'.$this->completeReasonKey()),
            'mark_no_show' => $allowedBy(in_array(AppointmentStatus::NoShow, $status->allowedTransitions(), true) && $guard->allowsNoShow($this->session, $status), 'markNoShow'),
            'restore' => $allowedBy($onQueueDay && in_array($status, [AppointmentStatus::Late, AppointmentStatus::NoShow], true), 'restore'),
            'cancel' => $allowedBy(! $remaining && in_array(AppointmentStatus::Cancelled, $status->allowedTransitions(), true), 'cancelForStaff'),
            // D-315: sama `can_approve`/`can_reject` kotak menunggu (aturan sesi `AppointmentSession::isOpenForApproval`).
            'approve' => $allowedBy($status === AppointmentStatus::PendingApproval && $this->session->isOpenForApproval(), 'approve'),
            'reject' => $allowedBy($status === AppointmentStatus::PendingApproval, 'reject'),
            // D-316: sama `can_reorder`/`can_reschedule` kotak; pengganti pending_approval menghalangi pindah (`Appointment::pendingReplacement`).
            'reorder' => $allowedBy($queueOpen && ! $passed && in_array($status, ReorderQueue::REORDERABLE_STATUSES, true), 'reorder'),
            'reschedule' => $allowedBy(app(RescheduleAppointment::class)->staffMayMove($this->session, $status), 'approve') && ! $user->isClinicalOnlyDoctor()
                && ! $this->pendingReplacement()->exists(),
        ];
    }

    /**
     * D-323: ringkasan jadwal lama permintaan ubah jadwal pasien yang menunggu persetujuan; tanpa id asal, identitas, catatan, atau
     * alasan pembatalan. Asal boleh di luar scope pengguna (keputusan user D-323). Relasi dimuat controller.
     *
     * @return array<string, string|null>|null
     */
    private function rescheduleFrom(): ?array
    {
        $origin = $this->status === AppointmentStatus::PendingApproval ? $this->rescheduledFromAppointment : null;
        if ($origin === null) {
            return null;
        }
        $session = $origin->session;

        return [
            'reference_number' => $origin->reference_number, 'status' => $origin->status->value, 'status_label' => $origin->status->label(),
            'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name, 'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            // Aturan `ApproveAppointment::originalToReplace` (D-131); teks asal berakhir sama halaman Persetujuan (D-246).
            'note' => match ($origin->status) {
                AppointmentStatus::Registered, AppointmentStatus::Late => Lang::string('appointments.calendar.reschedule_from.replaced'),
                AppointmentStatus::Cancelled, AppointmentStatus::NoShow => Lang::string("appointments.approval_origin_{$origin->status->value}"),
                AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::Completed => Lang::string('appointments.reschedule_original_in_progress', ['reference_number' => $origin->reference_number]),
                default => null,
            },
        ];
    }

    /** Kunci `queue.calendar.complete_reason.*` (domains/08-assistant-calendar/backend.md §7): `in_service` yang sampai sini berarti Policy menolak. */
    private function completeReasonKey(): string
    {
        // D-636: pada sesi Dibatalkan, pasien yang belum selesai mendapat alasan sesi dibatalkan; status akhir tetap memakai alasan pendaftarannya.
        $unfinished = in_array($this->status, [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService], true);
        if ($unfinished && $this->session->state === SessionState::Cancelled) {
            return 'session_cancelled';
        }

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
