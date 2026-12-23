<?php

namespace App\Actions\Appointments;

use App\Actions\Queue\EndServedSessionDelay;
use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentRescheduled;
use App\Support\AppointmentWhatsappMessage;
use App\Support\WhatsappSendChoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class RescheduleAppointment
{
    /** Status yang boleh dipindah petugas; dipakai juga flag `can_reschedule`/`reschedule` kalender asisten (D-316 (3)). */
    public const array STAFF_MOVABLE_STATUSES = [AppointmentStatus::Registered, AppointmentStatus::Late];

    /** Panjang kolom `appointment_events.reason` (migrasi `create_appointment_events_table`). */
    private const EVENT_REASON_LIMIT = 255;

    public function __construct(
        private readonly CreateOnlineAppointment $createOnlineAppointment,
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly LockSessionPractices $lockSessionPractices,
        private readonly EnsureSessionAllowsQueueAction $sessionGuard,
        private readonly EndServedSessionDelay $endServedSessionDelay,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

    /**
     * Mengembalikan booking pengganti; booking lama hanya dibatalkan langsung pada jalur petugas [D-131]. `$reason` hanya dipakai
     * jalur petugas (D-316 (a)): disimpan di audit dan digabung ke event pembatalan booking lama. `$whatsapp` wajib di jalur petugas (pesan
     * DIPINDAHKAN untuk pendaftaran pengganti, D-846, D-854) dan tidak boleh ada di jalur pasien.
     *
     * @throws LogicException bila pilihan tidak sesuai dengan jalurnya (kesalahan program)
     */
    public function handle(Appointment $appointment, User $actor, AppointmentSession $target, bool $byStaff, ?string $reason = null, ?WhatsappSendChoice $whatsapp = null): Appointment
    {
        if ($byStaff !== ($whatsapp !== null)) {
            throw new LogicException('Pilihan WhatsApp wajib pada pindah jadwal oleh petugas dan tidak dipakai pada pindah jadwal oleh pasien.');
        }
        // D-691: dokter dan cabang kedua sesi (bisa dua dokter) dikunci bersama, satu query urut id, sebelum sesi karena audit meminta kunci itu.
        $practices = $this->lockSessionPractices->read([$appointment->appointment_session_id, $target->id]);

        return DB::transaction(function () use ($appointment, $actor, $target, $byStaff, $reason, $whatsapp, $practices): Appointment {
            $this->lockSessionPractices->lock($practices);
            // domains/04-booking/data.md §3: kedua sesi dikunci dalam satu SELECT urut id agar tidak deadlock.
            $sessions = AppointmentSession::query()
                ->whereKey([$appointment->appointment_session_id, $target->id])->orderBy('id')->lockForUpdate()->get();
            // D-631: baris pasien dikunci segera sesudah kedua sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
            Patient::query()->lockForUpdate()->findOrFail($appointment->patient_id);
            $sessions->load(['doctor', 'branch']);
            $originalSession = $sessions->findOrFail($appointment->appointment_session_id);
            $original = Appointment::query()->with('patient.accountUser')->findOrFail($appointment->id);
            $original->setRelation('session', $originalSession);
            Gate::forUser($actor)->authorize($byStaff ? 'rescheduleForStaff' : 'reschedule', $original);
            $byStaff ? $this->ensureStaffMayMove($original, $originalSession) : $this->ensureSelfRescheduleAllowed($original);
            if ($original->pendingReplacement()->exists()) {
                throw ValidationException::withMessages(['status' => trans('appointments.reschedule_pending')]);
            }

            $targetSession = $sessions->findOrFail($target->id);
            // D-500: pendaftaran asal tidak dihitung pada pemeriksaan jam beririsan pengganti; pendaftaran aktif lain tetap dihitung.
            $replacement = $byStaff
                ? $this->createStaffAppointment->handle($actor, $original->patient, $targetSession, [$original->id])
                : $this->createOnlineAppointment->handle($actor, $original->patient, $targetSession, [$original->id]);
            $replacement->update(['rescheduled_from_appointment_id' => $original->id]);

            if ($byStaff) {
                $this->replaceOriginal($original, $replacement, $actor, $originalSession, 'staff_override', $reason);
                $replacement->setRelation('session', $targetSession);
                $whatsapp?->queueFor($this->queueWhatsapp, $this->whatsappMessage, $replacement, AppointmentWhatsappType::Rescheduled, $actor, $reason);
            } else {
                $this->recordAudit($original, $original->status, $replacement, $actor, 'self_request');
            }

            return $replacement;
        });
    }

    /**
     * Membatalkan booking lama karena pengganti sudah berlaku [domains/04-booking/spec.md §5]. Pemanggil wajib sudah
     * mengunci kedua sesi di transaksi yang sama (handle petugas dan ApproveAppointment).
     */
    public function replaceOriginal(Appointment $original, Appointment $replacement, User $actor, AppointmentSession $originalSession, string $method, ?string $staffReason = null): void
    {
        $original->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
        $from = $original->status;
        $reason = trans('appointments.reschedule_cancellation_reason', ['reference_number' => $replacement->reference_number]);
        $original->update([
            'status' => AppointmentStatus::Cancelled, 'cancelled_at' => now('UTC'),
            'cancelled_by_user_id' => $actor->id, 'cancellation_reason' => $reason,
        ]);
        // D-316 (a): rujukan ke pengganti tetap ada; alasan petugas digabung bila diisi ("Dipindahkan ke {ref}: {alasan}"). Kolom
        // `appointment_events.reason` maks 255 karakter: teks gabungan dipotong (rujukan di depan tetap utuh); alasan utuh ada di audit.
        $eventReason = $staffReason === null ? $reason : Str::limit("{$reason}: {$staffReason}", self::EVENT_REASON_LIMIT - 1, '…');
        $this->recordAppointmentEvent->statusChanged($original, from: $from, actor: $actor, reason: $eventReason);
        $this->endServedSessionDelay->handle($originalSession);
        $originalSession->increment('queue_version');
        $this->recordAudit($original, $from, $replacement, $actor, $method, $staffReason);

        $replacement->load('patient.accountUser');
        $accountUser = $replacement->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentRescheduled($replacement, $original);
            // D-103/131: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }

    private function ensureSelfRescheduleAllowed(Appointment $appointment): void
    {
        if ($appointment->status !== AppointmentStatus::Registered) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_status')]);
        }

        // OQ-05 masih terbuka: aturan sementara DL-45 memakai cutoff pembatalan mandiri.
        $minutes = (int) config('clinic.self_cancellation_cutoff_minutes');
        if (now('UTC')->greaterThan($appointment->session->starts_at->subMinutes($minutes))) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_cutoff', ['minutes' => $minutes])]);
        }
    }

    /**
     * Aturan status pindah jadwal petugas (D-131): Terdaftar atau Terlambat; Menunggu hanya sebagai pengecualian sempit bagi pasien
     * tersisa setelah sesi lewat (D-536, D-697; domains/04-booking/spec.md §4.7 butir 3). Dipakai juga flag aksi di kalender asisten
     * dan halaman detail pendaftaran.
     */
    public function staffMayMove(AppointmentSession $session, AppointmentStatus $status): bool
    {
        return in_array($status, self::STAFF_MOVABLE_STATUSES, true) || $this->sessionGuard->isRemainingAfterPassed($session, $status);
    }

    private function ensureStaffMayMove(Appointment $appointment, AppointmentSession $session): void
    {
        if (! $this->staffMayMove($session, $appointment->status)) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_status_staff')]);
        }
    }

    private function recordAudit(Appointment $original, AppointmentStatus $originalStatus, Appointment $replacement, User $actor, string $method, ?string $reason = null): void
    {
        activity('appointments')->causedBy($actor)->performedOn($replacement)->withProperties([
            'source' => $replacement->source->value,
            'before' => ['appointment_id' => $original->id, 'appointment_session_id' => $original->appointment_session_id, 'status' => $originalStatus->value],
            'after' => ['appointment_id' => $replacement->id, 'appointment_session_id' => $replacement->appointment_session_id, 'status' => $replacement->status->value],
            'method' => $method,
            // D-316 (a): hanya bila petugas mengisi alasan; tanpa alasan bentuk audit lama tidak berubah.
            ...($reason === null ? [] : ['reason' => $reason]),
        ])->log('reschedule_appointment');
    }
}
