<?php

namespace App\Http\Resources;

use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris kartu "perlu ditangani" jenis 1 (domains/04-booking/ui.md §2.7, PK-26): whitelist tanpa nama pasien atau data klinis.
 *
 * @mixin AppointmentSession
 */
class NeedsAttentionResource extends JsonResource
{
    /**
     * Prop `needsAttention` halaman petugas: satu kunci bersarang per jenis (kini hanya `sessions`); kunci tidak ada bila pengguna
     * tanpa izin `schedules.manage`.
     *
     * @param  array{rows: list<AppointmentSession>, total: int}|null  $sessions
     * @return array<string, mixed>
     */
    public static function props(?array $sessions, Request $request): array
    {
        if ($sessions === null) {
            return [];
        }

        return ['needsAttention' => ['sessions' => [
            'rows' => array_map(fn (AppointmentSession $session): array => self::make($session)->resolve($request), $sessions['rows']),
            'total' => $sessions['total'],
        ]]];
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
