<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kartu "perlu ditangani" jenis 1 (domains/04-booking/spec.md §4.13 butir 6, PK-26, D-529, D-561): sesi bertanda `attention_reason`
 * (dipasang dan dikosongkan oleh aturan jadwal dan sesi, D-670, D-686) yang tidak Dibatalkan, masih punya pendaftaran pemakai kuota, dan hari sesinya
 * belum berakhir (D-635), dalam lingkup praktik `schedules.manage`. Satu query tetap berapa pun jumlah sesi (baris + total lewat `COUNT(*) OVER ()`). Bentuk JSON milik resource.
 */
class NeedsAttentionSessions
{
    /** Banyak baris yang ditampilkan; selebihnya hanya masuk hitungan `total` (kalimat sisa di klien). */
    public const LIMIT = 5;

    /**
     * @return array{rows: list<AppointmentSession>, total: int}|null null bila `$user` tanpa izin `schedules.manage` (prop tidak dikirim)
     */
    public function build(User $user): ?array
    {
        if (! $user->can('schedules.manage')) {
            return null;
        }

        $sessions = AppointmentSession::query()
            ->whereNotNull('attention_reason')
            ->where('state', '!=', SessionState::Cancelled)
            ->whereHas('appointments', $this->filterConsumingCapacity(...))
            ->notPassed()
            ->whereExists(DoctorBranch::query()->operableBy($user, 'schedules.manage')->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'appointment_sessions.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'appointment_sessions.branch_id'));

        $rows = $sessions->join('doctors', 'doctors.id', '=', 'appointment_sessions.doctor_id')
            ->join('branches', 'branches.id', '=', 'appointment_sessions.branch_id')
            ->select('appointment_sessions.*', 'doctors.display_name as doctor_name', 'branches.name as branch_name', 'branches.timezone as branch_timezone')
            ->selectRaw('COUNT(*) OVER () AS total_rows')
            ->withCount(['appointments as appointment_count' => $this->filterConsumingCapacity(...)])
            ->orderBy('appointment_sessions.starts_at')->orderBy('appointment_sessions.id')->limit(self::LIMIT)->get();

        return ['rows' => array_values($rows->all()), 'total' => (int) ($rows->first()?->getAttribute('total_rows') ?? 0)];
    }

    /** @param Builder<Appointment> $query */
    private function filterConsumingCapacity(Builder $query): void
    {
        $query->consumingCapacity();
    }
}
