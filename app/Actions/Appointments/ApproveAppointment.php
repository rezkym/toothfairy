<?php

namespace App\Actions\Appointments;

use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Support\AppointmentWhatsappMessage;
use App\Support\WhatsappSendChoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveAppointment
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly RescheduleAppointment $rescheduleAppointment,
        private readonly EnsureNoOverlappingAppointment $ensureNoOverlappingAppointment,
        private readonly LockSessionPractices $lockSessionPractices,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

    /** D-846, D-849: pesan DISETUJUI hanya untuk pendaftaran yang disetujui; pendaftaran asal yang diganti tidak diberi pesan. */
    public function handle(Appointment $appointment, User $approver, WhatsappSendChoice $whatsapp): Appointment
    {
        // D-691: hanya pengganti ubah jadwal menulis audit (replaceOriginal) yang meminta kunci dokter dan cabang lewat FK; persetujuan biasa
        // tidak, sehingga tidak mengunci dokter. Kedua sesi (bisa dua dokter) dikunci bersama sebelum sesi, dibaca sebelum transaksi.
        $practices = $appointment->rescheduled_from_appointment_id === null ? null : $this->lockSessionPractices->read([
            $appointment->appointment_session_id,
            Appointment::query()->whereKey($appointment->rescheduled_from_appointment_id)->valueOrFail('appointment_session_id'),
        ]);

        return DB::transaction(function () use ($appointment, $approver, $whatsapp, $practices): Appointment {
            if ($practices !== null) {
                $this->lockSessionPractices->lock($practices);
            }
            // Schema §5.1, D-131: pengganti reschedule mengunci sesi lama dan baru dalam satu SELECT urut id.
            $sessions = AppointmentSession::query()
                ->where(function (Builder $query) use ($appointment): void {
                    $query->whereKey($appointment->appointment_session_id);
                    if ($appointment->rescheduled_from_appointment_id !== null) {
                        $query->orWhereIn('id', Appointment::query()->select('appointment_session_id')->whereKey($appointment->rescheduled_from_appointment_id));
                    }
                })->orderBy('id')->lockForUpdate()->get();
            // D-631: baris pasien dikunci segera sesudah sesi, sebelum bacaan biasa lain (snapshot REPEATABLE READ).
            $patient = Patient::query()->lockForUpdate()->findOrFail($appointment->patient_id);
            $sessions->load(['doctor', 'branch']);
            $session = $sessions->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($approver)->authorize('approve', $currentAppointment);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Registered);

            if (! $session->isOpenForApproval()) {
                throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
            }

            $original = $this->originalToReplace($currentAppointment);
            // D-500: pendaftaran ini sendiri dan pendaftaran asal yang akan dibatalkan di transaksi ini tidak dihitung.
            $this->ensureNoOverlappingAppointment->handle(
                $patient, $session->starts_at, $session->ends_at, array_values(array_filter([$currentAppointment->id, $original?->id])),
                EnsureNoOverlappingAppointment::STAFF_MESSAGE,
            );

            $nextQueueNumber = $session->nextQueueNumber();
            $currentAppointment->update([
                'status' => AppointmentStatus::Registered,
                'approved_by_user_id' => $approver->id,
                'approved_at' => now(),
                'queue_number' => $nextQueueNumber,
                'sort_order' => $nextQueueNumber,
            ]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::PendingApproval, actor: $approver);
            $session->increment('queue_version');
            $currentAppointment->setRelation('patient', $patient);
            $whatsapp->queueFor($this->queueWhatsapp, $this->whatsappMessage, $currentAppointment, AppointmentWhatsappType::Approved, $approver);

            if ($original !== null) {
                $originalSession = $sessions->findOrFail($original->appointment_session_id);
                $this->rescheduleAppointment->replaceOriginal($original, $currentAppointment, $approver, $originalSession, 'approval');

                return $currentAppointment;
            }

            $currentAppointment->load('patient.accountUser');
            $accountUser = $currentAppointment->patient->accountUser;
            if ($accountUser !== null) {
                $notification = new AppointmentApproved($currentAppointment);
                // D-103/120: pengiriman menunggu commit transaksi aplikasi terluar.
                DB::afterCommit(fn () => $accountUser->notify($notification));
            }

            return $currentAppointment;
        });
    }

    /** D-131: booking lama yang masih memakai kuota dibatalkan; yang sudah berakhir dibiarkan; yang sudah berjalan menolak persetujuan. */
    private function originalToReplace(Appointment $appointment): ?Appointment
    {
        if ($appointment->rescheduled_from_appointment_id === null) {
            return null;
        }
        $original = Appointment::query()->findOrFail($appointment->rescheduled_from_appointment_id);

        return match ($original->status) {
            AppointmentStatus::Registered, AppointmentStatus::Late => $original,
            AppointmentStatus::Cancelled, AppointmentStatus::Rejected, AppointmentStatus::NoShow => null,
            default => throw ValidationException::withMessages([
                'status' => trans('appointments.reschedule_original_in_progress', ['reference_number' => $original->reference_number]),
            ]),
        };
    }
}
