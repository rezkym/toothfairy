<?php

namespace App\Actions\Appointments;

use App\Actions\Queue\EndServedSessionDelay;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentCancelledWithSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Membatalkan semua pendaftaran yang masih berjalan karena sesinya dibatalkan petugas (domains/04-booking/spec.md §4.9). Pemanggil
 * wajib sudah mengunci dokter lalu sesi di transaksi yang sama, dan menaikkan `queue_version` sesi.
 */
class CancelSessionAppointments
{
    /** Penanda jalur ini di audit `cancel_appointment`; daftar pasien terdampak mengenali "batal karena sesi" dari nilai ini. */
    public const string AUDIT_METHOD = 'session_cancelled';

    /** Status yang masih berjalan. Sedang Diperiksa tidak termasuk karena menahan pembatalan sesi. Dipakai juga pratinjau penerima WhatsApp batal sesi (D-853). */
    public const array CANCELLED_STATUSES = [
        AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting,
    ];

    public function __construct(
        private readonly RecordAppointmentCancellation $recordAppointmentCancellation,
        private readonly EndServedSessionDelay $endServedSessionDelay,
    ) {}

    /**
     * @param  CarbonImmutable  $startsAt  jam mulai yang dikenal pasien, yaitu sebelum perubahan sesi dalam simpanan yang sama
     * @param  CarbonImmutable  $endsAt  jam selesai yang dikenal pasien
     * @return Collection<int, Appointment> pendaftaran yang dibatalkan, urut id
     *
     * @throws ValidationException bila ada pasien Sedang Diperiksa
     */
    public function handle(AppointmentSession $session, User $actor, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Collection
    {
        $this->ensureNobodyInService($session);

        $appointments = $session->appointments()->whereIn('status', self::CANCELLED_STATUSES)->with('patient.accountUser')->orderBy('id')->get();
        $reason = trans('appointments.cancelled_with_session_reason');
        foreach ($appointments as $appointment) {
            $appointment->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
            $this->recordAppointmentCancellation->handle($appointment, $actor, $reason, self::AUDIT_METHOD);
            $this->notifyAccountUser($appointment, $startsAt, $endsAt, $session->branch->timezone);
        }
        $this->endServedSessionDelay->handle($session);

        return $appointments;
    }

    private function ensureNobodyInService(AppointmentSession $session): void
    {
        $inService = $session->appointments()->where('status', AppointmentStatus::InService)->with('patient')->orderBy('id')->first();
        if ($inService !== null) {
            throw ValidationException::withMessages(['state' => trans('sessions.patient_in_service', ['name' => $inService->patient->name])]);
        }
    }

    private function notifyAccountUser(Appointment $appointment, CarbonImmutable $startsAt, CarbonImmutable $endsAt, string $timezone): void
    {
        $accountUser = $appointment->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentCancelledWithSession($appointment, $startsAt, $endsAt, $timezone);
            // D-103: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }
}
