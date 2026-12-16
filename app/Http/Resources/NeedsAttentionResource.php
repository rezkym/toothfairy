<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/**
 * Kartu "perlu ditangani" (domains/04-booking/ui.md §2.7): `make()` memberi satu baris jenis sesi berpasien (PK-26, whitelist tanpa nama
 * pasien atau data klinis); `props()` merakit kedua jenis, termasuk baris pasien tersisa (PK-38).
 *
 * @mixin AppointmentSession
 */
class NeedsAttentionResource extends JsonResource
{
    /**
     * Prop `needsAttention` halaman petugas: satu kunci bersarang per jenis yang boleh dilihat pengguna (`sessions` bagi pemegang
     * `schedules.manage`, `appointments` bagi pemegang `queue.manage`); kunci jenis atau `needsAttention` sendiri tidak ada bila
     * tidak ada hak sama sekali.
     *
     * @param  array{rows: list<AppointmentSession>, total: int}|null  $sessions
     * @param  array{rows: list<Appointment>, total: int, canReschedule: bool}|null  $appointments
     * @return array<string, mixed>
     */
    public static function props(?array $sessions, ?array $appointments, Request $request): array
    {
        $kinds = [];
        if ($sessions !== null) {
            $kinds['sessions'] = [
                'rows' => array_map(fn (AppointmentSession $session): array => self::make($session)->resolve($request), $sessions['rows']),
                'total' => $sessions['total'],
            ];
        }
        if ($appointments !== null) {
            $kinds['appointments'] = [
                'rows' => array_map(fn (Appointment $appointment): array => self::remaining($appointment, $appointments['canReschedule']), $appointments['rows']),
                'total' => $appointments['total'],
                // D-699: kalimat kedua dialog Tandai Tidak Hadir bagi pasien tersisa; satu sumber untuk kartu, panel kalender, dan halaman detail.
                'no_show_notice' => Lang::string('queue.no_show_remaining_notice'),
            ];
        }

        return $kinds === [] ? [] : ['needsAttention' => $kinds];
    }

    /**
     * Satu baris pasien tersisa (domains/04-booking/ui.md §2.7): whitelist nama pasien dan nomor antrean, tanpa NIK, HP, alamat, atau data klinis.
     *
     * @return array<string, mixed>
     */
    private static function remaining(Appointment $appointment, bool $canReschedule): array
    {
        $timezone = (string) $appointment->getAttribute('branch_timezone');
        $startsAt = CarbonImmutable::parse($appointment->getAttribute('session_starts_at'), 'UTC');
        $endsAt = CarbonImmutable::parse($appointment->getAttribute('session_ends_at'), 'UTC');

        return [
            'appointment_id' => $appointment->id,
            'session_id' => $appointment->appointment_session_id,
            'doctor_id' => $appointment->getAttribute('session_doctor_id'),
            'branch_id' => $appointment->getAttribute('session_branch_id'),
            'patient_name' => $appointment->getAttribute('patient_name'),
            'queue_number' => $appointment->queue_number,
            'status' => $appointment->status->value,
            'status_label' => $appointment->status->label(),
            'date' => ClinicClock::toBranchTimezone($startsAt, $timezone)->toDateString(),
            'date_label' => ClinicClock::sessionDate($startsAt, $timezone),
            'time_label' => ClinicClock::sessionTimeRange($startsAt, $endsAt, $timezone),
            'doctor_name' => $appointment->getAttribute('doctor_name'),
            'branch_name' => $appointment->getAttribute('branch_name'),
            'can_reschedule' => $canReschedule && $appointment->getAttribute('can_reschedule_scope') !== null && ! $appointment->getAttribute('has_pending_replacement'),
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $timezone = (string) $this->getAttribute('branch_timezone');

        return [
            'session_id' => $this->id,
            'doctor_id' => $this->doctor_id,
            'branch_id' => $this->branch_id,
            'date' => ClinicClock::toBranchTimezone($this->starts_at, $timezone)->toDateString(),
            'date_label' => ClinicClock::sessionDate($this->starts_at, $timezone),
            'time_label' => ClinicClock::sessionTimeRange($this->starts_at, $this->ends_at, $timezone),
            'doctor_name' => $this->getAttribute('doctor_name'),
            'branch_name' => $this->getAttribute('branch_name'),
            'appointment_count' => (int) $this->getAttribute('appointment_count'),
            'reason' => $this->attention_reason->value,
            'reason_label' => $this->attention_reason->label(),
        ];
    }
}
