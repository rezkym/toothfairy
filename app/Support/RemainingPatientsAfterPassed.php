<?php

namespace App\Support;

use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kartu "perlu ditangani" jenis kedua (domains/04-booking/spec.md §4.13 butir 6, PK-38, D-536, D-561, D-635, D-698): pasien Terdaftar,
 * Terlambat, atau Menunggu pada sesi yang sudah lewat dan tidak Dibatalkan (`AppointmentSession::scopePassed`, predikat yang sama dengan
 * `EnsureSessionAllowsQueueAction::isRemainingAfterPassed`), dalam lingkup praktik yang boleh dijalankan antreannya pengguna
 * (`queue.manage`, scope yang sama dengan daftar sesi antrean). Satu query tetap berapa pun jumlah pasien (baris + total lewat
 * `COUNT(*) OVER ()`); hak Pindah jadwal per baris dihitung di query yang sama. Bentuk JSON milik resource.
 */
class RemainingPatientsAfterPassed
{
    /** Banyak baris yang ditampilkan; selebihnya hanya masuk hitungan `total` (kalimat sisa di klien). */
    public const LIMIT = 5;

    /**
     * @return array{rows: list<Appointment>, total: int, canReschedule: bool}|null null bila `$user` tanpa izin `queue.manage`
     *                                                                              (kunci prop tidak dikirim)
     */
    public function build(User $user): ?array
    {
        if (! $user->can('queue.manage')) {
            return null;
        }

        // Pindah jadwal petugas = Policy `rescheduleForStaff`: hak `appointments.manage` pada praktik itu, kecuali dokter murni (D-266).
        $canReschedule = ! $user->isClinicalOnlyDoctor();

        $rows = Appointment::query()
            ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id')
            ->join('doctors', 'doctors.id', '=', 'appointment_sessions.doctor_id')
            ->join('branches', 'branches.id', '=', 'appointment_sessions.branch_id')
            ->join('patients', 'patients.id', '=', 'appointments.patient_id')
            ->whereIn('appointments.status', EnsureSessionAllowsQueueAction::REMAINING_STATUSES)
            ->whereHas('session', fn (Builder $session) => $session->passed()->where('state', '!=', SessionState::Cancelled))
            ->whereExists($this->practiceScope($user, 'queue.manage'))
            ->select('appointments.*', 'appointment_sessions.starts_at as session_starts_at', 'appointment_sessions.ends_at as session_ends_at',
                'appointment_sessions.doctor_id as session_doctor_id', 'appointment_sessions.branch_id as session_branch_id',
                'doctors.display_name as doctor_name', 'branches.name as branch_name', 'branches.timezone as branch_timezone', 'patients.name as patient_name')
            ->selectRaw('COUNT(*) OVER () AS total_rows')
            ->addSelect(['can_reschedule_scope' => $this->practiceScope($user, 'appointments.manage')->limit(1)])
            ->withExists('pendingReplacement as has_pending_replacement')
            ->orderBy('appointment_sessions.starts_at')->orderBy('appointments.sort_order')->orderBy('appointments.id')
            ->limit(self::LIMIT)->get();

        return ['rows' => array_values($rows->all()), 'total' => (int) ($rows->first()?->getAttribute('total_rows') ?? 0), 'canReschedule' => $canReschedule];
    }

    /** @return Builder<DoctorBranch> praktik sesi baris yang boleh dioperasikan `$user` untuk `$permission` */
    private function practiceScope(User $user, string $permission): Builder
    {
        return DoctorBranch::query()->operableBy($user, $permission)->selectRaw('1')
            ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
            ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id');
    }
}
