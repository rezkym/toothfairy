<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\EnsureNoOverlappingAppointment;
use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * D-152 (PRD QUEUE-08): `late`/`no_show` → `waiting` di posisi pilihan petugas (setelah `$afterAppointmentId`,
 * default paling akhir). Pendaftaran di belakang posisi itu bergeser +1 dan masing-masing dicatat `reordered`.
 *
 * D-640 (domains/05-queue/spec.md §Tidak Hadir dan pemulihan): Tidak Hadir sudah melepas kuota, jadi bila sesi sudah penuh lagi
 * pemulihan butuh `$confirmFullSession` dari petugas; dengan konfirmasi pasien tetap dipulihkan dan kuota boleh terlewati.
 * Terlambat tidak pernah ditanya (masih memakai kuota). Urutan: izin, sesi Dibatalkan, status asal, hari sesi, irisan jam, sesi penuh.
 */
class RestoreAppointmentToQueue
{
    /** Baris yang boleh menjadi acuan posisi: masih ada di antrean sesi. */
    private const ANCHOR_STATUSES = [
        AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::Late,
    ];

    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
    ) {}

    public function handle(Appointment $appointment, User $actor, ?int $afterAppointmentId = null, bool $confirmFullSession = false): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $afterAppointmentId, $confirmFullSession): Appointment {
            $session = AppointmentSession::query()->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            // D-631: baris pasien dikunci segera sesudah sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
            $patient = Patient::query()->lockForUpdate()->findOrFail($appointment->patient_id);
            $session->load(['doctor', 'branch']);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('restore', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $this->ensureRestorable($currentAppointment->status);
            $this->ensureSessionAllowsQueueAction->ensureOnSessionDay($session);
            // Tidak Hadir tidak dihitung sebagai berjalan, jadi pemulihan mengaktifkannya lagi dan tunduk pada aturan jam beririsan
            // (spec 04 §4.3, 05-queue §Tidak Hadir dan pemulihan). Terlambat sudah dihitung: tidak ada yang berubah.
            if ($currentAppointment->status === AppointmentStatus::NoShow) {
                $this->ensureNoOverlappingAppointment->handle(
                    $patient, $session->starts_at, $session->ends_at, [$currentAppointment->id], EnsureNoOverlappingAppointment::STAFF_MESSAGE, 'status',
                );
                $this->ensureConfirmedWhenSessionFull($session, $patient, $confirmFullSession);
            }

            $from = $currentAppointment->status;
            $sortOrder = $afterAppointmentId === null
                ? (int) Appointment::query()->where('appointment_session_id', $session->id)->max('sort_order') + 1
                : $this->insertAfter($currentAppointment, $afterAppointmentId, $actor);
            $currentAppointment->update([
                'status' => AppointmentStatus::Waiting, 'sort_order' => $sortOrder,
                'checked_in_at' => $currentAppointment->checked_in_at ?? now('UTC'),
            ]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: $from, actor: $actor);
            $session->increment('queue_version');

            return $currentAppointment;
        });
    }

    /** Dihitung sesudah kunci sesi, jadi hasilnya tidak berubah oleh pendaftaran lain yang bersamaan (D-640). */
    private function ensureConfirmedWhenSessionFull(AppointmentSession $session, Patient $patient, bool $confirmFullSession): void
    {
        if ($confirmFullSession) {
            return;
        }

        if ($session->appointments()->consumingCapacity()->count() >= $session->capacity) {
            throw ValidationException::withMessages(['confirm_full_session' => trans('queue.restore_session_full', ['name' => $patient->name])]);
        }
    }

    /** Pesan sama D-48; `registered` → `waiting` sah di enum tetapi itu check-in, bukan Pulihkan. */
    private function ensureRestorable(AppointmentStatus $from): void
    {
        if (! in_array($from, [AppointmentStatus::Late, AppointmentStatus::NoShow], true)) {
            throw ValidationException::withMessages(['status' => sprintf(
                'Status pendaftaran tidak dapat diubah dari "%s" ke "%s".', $from->label(), AppointmentStatus::Waiting->label(),
            )]);
        }
    }

    /** Mengembalikan `sort_order` baru; sesi sudah terkunci oleh pemanggil. */
    private function insertAfter(Appointment $target, int $afterAppointmentId, User $actor): int
    {
        $anchor = Appointment::query()->where('appointment_session_id', $target->appointment_session_id)
            ->whereIn('status', self::ANCHOR_STATUSES)->whereKeyNot($target->id)->find($afterAppointmentId);
        if ($anchor === null) {
            throw ValidationException::withMessages(['after_appointment_id' => trans('queue.invalid_position')]);
        }

        $reason = trans('queue.restored_reorder_reason', ['number' => $target->queue_number]);
        Appointment::query()->where('appointment_session_id', $target->appointment_session_id)
            ->where('sort_order', '>', $anchor->sort_order)->whereKeyNot($target->id)->orderBy('id')->get()
            ->each(function (Appointment $row) use ($actor, $reason): void {
                $fromSortOrder = $row->sort_order;
                $row->update(['sort_order' => $fromSortOrder + 1]);
                $this->recordAppointmentEvent->reordered($row, fromSortOrder: $fromSortOrder, actor: $actor, reason: $reason);
            });

        return $anchor->sort_order + 1;
    }
}
