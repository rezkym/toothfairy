<?php

namespace App\Actions\Queue;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;

/**
 * D-496, D-509, D-638 (domains/05-queue/spec.md §Satu pemeriksaan aktif per dokter dan per pasien): Panggil ditolak bila dokter sesi
 * itu masih punya pasien Sedang Diperiksa di sesi lain mana pun, lalu bila pasien yang dipanggil sedang diperiksa di sesi lain di
 * cabang mana pun. Status pasien tertinggal tidak pernah diubah. Satu query per pemeriksaan. Pemanggil wajib sudah mengunci dokter,
 * sesi, dan baris pasien ([StartAppointmentService::lockForCall]) sebelum bacaan biasa mana pun, supaya bacaan ini melihat Panggil
 * paralel yang sudah di-commit.
 */
class EnsureNoActiveExaminationElsewhere
{
    /** @throws ValidationException */
    public function handle(Appointment $appointment, AppointmentSession $session): void
    {
        $doctorBusy = $this->inServiceElsewhere($session)->where('appointment_sessions.doctor_id', $session->doctor_id)->first();
        if ($doctorBusy !== null) {
            $start = CarbonImmutable::parse($doctorBusy->starts_at, 'UTC');
            $end = CarbonImmutable::parse($doctorBusy->ends_at, 'UTC');

            throw ValidationException::withMessages(['status' => trans('queue.doctor_in_service_elsewhere', [
                'name' => $doctorBusy->patient_name,
                'number' => $doctorBusy->queue_number,
                'date' => ClinicClock::sessionDate($start, $doctorBusy->branch_timezone),
                'time' => ClinicClock::sessionTimeRange($start, $end, $doctorBusy->branch_timezone),
            ])]);
        }

        $patientBusy = $this->inServiceElsewhere($session)->where('appointments.patient_id', $appointment->patient_id)->first();
        if ($patientBusy !== null) {
            throw ValidationException::withMessages(['status' => trans('queue.patient_in_service_elsewhere', [
                'name' => $patientBusy->patient_name,
                'branch' => $patientBusy->branch_name,
            ])]);
        }
    }

    /** Pendaftaran Sedang Diperiksa di sesi mana pun selain sesi sasaran, paling awal menurut jam sesi lalu ID. */
    private function inServiceElsewhere(AppointmentSession $session): QueryBuilder
    {
        return Appointment::query()
            ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id')
            ->join('branches', 'branches.id', '=', 'appointment_sessions.branch_id')
            ->join('patients', 'patients.id', '=', 'appointments.patient_id')
            ->select([
                'appointments.queue_number', 'patients.name as patient_name', 'appointment_sessions.starts_at',
                'appointment_sessions.ends_at', 'branches.name as branch_name', 'branches.timezone as branch_timezone',
            ])
            ->where('appointments.status', AppointmentStatus::InService)
            ->where('appointments.appointment_session_id', '!=', $session->id)
            ->orderBy('appointment_sessions.starts_at')->orderBy('appointments.id')
            ->toBase();
    }
}
