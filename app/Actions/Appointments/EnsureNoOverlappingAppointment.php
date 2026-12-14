<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Satu pasien tidak boleh punya dua pendaftaran berjalan yang jam sesinya beririsan, di cabang mana pun (domains/04-booking/spec.md
 * §4.3, D-491, D-630). Satu-satunya tempat rumus irisan dipakai untuk pasien: semua jam UTC, interval setengah terbuka
 * [mulai, selesai), bentrok bila mulaiA < selesaiB dan mulaiB < selesaiA; tepat bersambung diperbolehkan
 * (domains/03-schedule-sessions/data.md §2). Yang dihitung: status `AppointmentStatus::blocksOverlappingBooking()`; status sesi
 * lain tidak ikut disaring, yang menentukan adalah status pendaftarannya.
 *
 * Pemanggil wajib sudah mengunci baris pasien (D-631): segera setelah kunci sesi dan sebelum bacaan biasa mana pun, karena bacaan
 * biasa membuka snapshot REPEATABLE READ yang tidak melihat pendaftaran yang di-commit proses lain selama menunggu kunci.
 */
class EnsureNoOverlappingAppointment
{
    /** Teks jalur pasien (daring, pindah jadwal mandiri): tanpa nomor referensi (D-632). */
    public const string PATIENT_MESSAGE = 'appointments.overlapping_booking';

    /** Teks jalur petugas (walk-in, pindah jadwal petugas, persetujuan, pulihkan antrean): memuat nomor referensi yang bentrok (D-632). */
    public const string STAFF_MESSAGE = 'appointments.overlapping_booking_staff';

    /**
     * @param  list<int>  $excludedAppointmentIds  pendaftaran yang tidak dihitung: dirinya sendiri dan pendaftaran asal yang sedang dipindah (D-500)
     * @param  'appointments.overlapping_booking'|'appointments.overlapping_booking_staff'  $messageKey
     *
     * @throws ValidationException
     */
    public function handle(Patient $patient, CarbonInterface $startsAt, CarbonInterface $endsAt, array $excludedAppointmentIds, string $messageKey, string $errorKey = 'patient_id'): void
    {
        $clash = $this->overlapping($startsAt, $endsAt)
            ->where('appointments.patient_id', $patient->id)
            ->whereNotIn('appointments.id', $excludedAppointmentIds)
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages([$errorKey => $this->message($messageKey, $clash)]);
        }
    }

    /**
     * Geser jam atau tanggal sesi (D-633): jam baru sesi `$session` tidak boleh beririsan dengan pendaftaran berjalan lain milik pasien
     * yang berjalan di sesi itu. Pendaftaran di sesi itu sendiri tidak dihitung; pasien pertama menurut id yang bentrok yang disebut.
     *
     * @throws ValidationException
     */
    public function handleSessionShift(AppointmentSession $session): void
    {
        $clash = $this->overlapping($session->starts_at, $session->ends_at)
            ->whereIn('appointments.patient_id', Appointment::query()->select('patient_id')
                ->where('appointment_session_id', $session->id)->whereIn('status', AppointmentStatus::overlapBlockingValues()))
            ->where('appointments.appointment_session_id', '!=', $session->id)
            ->reorder()->orderBy('appointments.patient_id')->orderBy('appointment_sessions.starts_at')->orderBy('appointments.id')
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['start_time' => $this->message('sessions.patient_overlap', $clash)]);
        }
    }

    /**
     * Id pasien yang berjalan di sesi `$session`, dibaca SEBELUM transaksi geser sesi (bacaan biasa di luar transaksi tidak membuka
     * snapshot; bacaan mengunci pada `appointments` menahan gap lock dan membuat INSERT pendaftaran di proses lain saling menunggu
     * dengan kunci pasien, jadi dihindari). Pendaftaran yang masuk sesi ini sesudah bacaan ini tetap diperiksa oleh `handleSessionShift`.
     *
     * @return list<int>
     */
    public function patientIdsOfSession(AppointmentSession $session): array
    {
        return array_values(Appointment::query()->where('appointment_session_id', $session->id)
            ->whereIn('status', AppointmentStatus::overlapBlockingValues())->distinct()->pluck('patient_id')->all());
    }

    /**
     * Mengunci baris pasien (urut id) untuk geser sesi, sesudah kunci dokter dan sesi (D-631). Dikunci lewat primary key.
     *
     * @param  list<int>  $patientIds
     */
    public function lockPatients(array $patientIds): void
    {
        if ($patientIds === []) {
            return;
        }

        Patient::query()->whereKey($patientIds)->orderBy('id')->lockForUpdate()->get();
    }

    private function overlapping(CarbonInterface $startsAt, CarbonInterface $endsAt): QueryBuilder
    {
        return Appointment::query()
            ->join('appointment_sessions', 'appointment_sessions.id', '=', 'appointments.appointment_session_id')
            ->join('branches', 'branches.id', '=', 'appointment_sessions.branch_id')
            ->join('patients', 'patients.id', '=', 'appointments.patient_id')
            ->select([
                'appointments.reference_number', 'patients.name as patient_name', 'appointment_sessions.starts_at',
                'appointment_sessions.ends_at', 'branches.name as branch_name', 'branches.timezone as branch_timezone',
            ])
            ->whereIn('appointments.status', AppointmentStatus::overlapBlockingValues())
            ->where('appointment_sessions.starts_at', '<', $endsAt->toImmutable()->utc())
            ->where('appointment_sessions.ends_at', '>', $startsAt->toImmutable()->utc())
            ->orderBy('appointment_sessions.starts_at')->orderBy('appointments.id')
            ->toBase();
    }

    private function message(string $messageKey, stdClass $clash): string
    {
        $start = CarbonImmutable::parse($clash->starts_at, 'UTC')->setTimezone($clash->branch_timezone);
        $end = CarbonImmutable::parse($clash->ends_at, 'UTC')->setTimezone($clash->branch_timezone);

        return __($messageKey, [
            'name' => $clash->patient_name,
            'reference_number' => $clash->reference_number,
            'date' => $start->translatedFormat('l, j F Y'),
            'time' => $start->format('H.i').'–'.$end->format('H.i').' '.$end->format('T'),
            'branch' => $clash->branch_name,
        ]);
    }
}
