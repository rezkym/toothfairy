<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StartAppointmentService
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
        private readonly EnsureNoActiveExaminationElsewhere $ensureNoActiveExaminationElsewhere,
    ) {}

    public function handle(Appointment $appointment, User $actor): Appointment
    {
        // D-638 (c): id dokter dibaca sebelum transaksi; bacaan biasa di luar transaksi tidak membuka snapshot.
        $doctorId = AppointmentSession::query()->whereKey($appointment->appointment_session_id)->valueOrFail('doctor_id');

        return DB::transaction(function () use ($appointment, $actor, $doctorId): Appointment {
            $session = $this->lockForCall($doctorId, $appointment->appointment_session_id, $appointment->patient_id);
            $session->load(['doctor', 'branch']);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('startService', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::InService);
            $this->ensureSessionAllowsQueueAction->ensureOnSessionDay($session);
            $this->ensureNobodyInService($session);
            $this->ensureNoActiveExaminationElsewhere->handle($currentAppointment, $session);

            $currentAppointment->update(['status' => AppointmentStatus::InService]);
            $visit = $currentAppointment->visit()->create([
                'patient_id' => $currentAppointment->patient_id,
                'doctor_id' => $session->doctor_id,
                'branch_id' => $session->branch_id,
                'started_at' => now('UTC'),
            ]);
            // D-713: Panggil pertama pada sesi mengisi jam mulai praktik sebenarnya; Panggil berikutnya tidak mengubahnya.
            $session->actual_started_at ??= $visit->started_at;
            $session->current_appointment_id = $currentAppointment->id;
            $session->queue_version++;
            $session->save();
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::Waiting, actor: $actor);

            return $currentAppointment;
        });
    }

    /**
     * D-638 (c), D-631: urutan kunci dokter, sesi, lalu baris pasien (domains/05-queue/data.md §3). Dipasang sebelum bacaan biasa
     * mana pun, termasuk eager load dan Gate, karena bacaan biasa pada MySQL REPEATABLE READ membuka snapshot yang tidak melihat
     * Panggil paralel yang di-commit selama menunggu kunci. Wajib dipanggil di dalam transaksi.
     */
    public function lockForCall(int $doctorId, int $sessionId, ?int $patientId): AppointmentSession
    {
        Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        $session = AppointmentSession::query()->lockForUpdate()->findOrFail($sessionId);
        if ($patientId !== null) {
            Patient::query()->lockForUpdate()->findOrFail($patientId);
        }

        return $session;
    }

    /** DL-36, D-147: dicek dari status appointment pada sesi terkunci, bukan hanya pointer. */
    private function ensureNobodyInService(AppointmentSession $session): void
    {
        $serving = $session->appointments()->where('status', AppointmentStatus::InService)->orderBy('id')->first();
        if ($serving !== null) {
            throw ValidationException::withMessages([
                'status' => trans('queue.another_in_service', ['number' => $serving->queue_number]),
            ]);
        }
    }
}
