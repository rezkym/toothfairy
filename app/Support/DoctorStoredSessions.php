<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sesi tersimpan satu dokter di semua cabang, dibaca dengan satu query untuk dibandingkan dengan slot jadwal. Pemanggil wajib sudah
 * mengunci baris dokter (domains/03-schedule-sessions/data.md §3).
 */
final class DoctorStoredSessions
{
    /** @var array<string, true> kunci slot yang sudah pernah terbit */
    private array $issuedSlots = [];

    /** @var list<array{int|null, array{int, int}}> id jadwal asal dan interval sesi yang tidak Dibatalkan */
    private array $active = [];

    /**
     * Sesi yang jamnya atau slot asalnya berakhir sesudah `$endingAfter`: sesi yang dimajukan dan sudah selesai tetap mengingat slot asal
     * yang masih mendatang.
     *
     * @param  int|null  $exceptSessionId  sesi yang sedang diubah: jamnya tidak dihitung, slot asalnya tetap dianggap sudah terbit
     */
    public function __construct(int $doctorId, CarbonImmutable $endingAfter, ?int $exceptSessionId = null)
    {
        $rows = AppointmentSession::query()->where('doctor_id', $doctorId)
            ->where(fn (Builder $query) => $query->where('ends_at', '>', $endingAfter)->orWhere('issued_ends_at', '>', $endingAfter))
            ->toBase()->get(['id', 'practice_schedule_id', 'starts_at', 'ends_at', 'issued_starts_at', 'issued_ends_at', 'state']);
        foreach ($rows as $row) {
            $scheduleId = $row->practice_schedule_id === null ? null : (int) $row->practice_schedule_id;
            if ($scheduleId !== null && $row->issued_starts_at !== null) {
                $this->issuedSlots[self::slotKey($scheduleId, self::interval($row->issued_starts_at, $row->issued_ends_at))] = true;
            }
            if ($row->state !== SessionState::Cancelled->value && (int) $row->id !== $exceptSessionId) {
                $this->active[] = [$scheduleId, self::interval($row->starts_at, $row->ends_at)];
            }
        }
    }

    /** Satu-satunya syarat "slot sudah pernah terbit": ada sesi, status apa pun, yang mengingat slot jadwal itu (jam mulai dan selesai saat terbit). */
    public function hasIssued(ScheduleSlot $slot): bool
    {
        return isset($this->issuedSlots[self::slotKey($slot->practiceScheduleId, $slot->interval())]);
    }

    /**
     * Jam sesi yang tidak Dibatalkan; `$exceptScheduleId` mengecualikan sesi yang terbit dari jadwal itu.
     *
     * @return list<array{int, int}>
     */
    public function activeIntervals(?int $exceptScheduleId = null): array
    {
        $intervals = [];
        foreach ($this->active as [$scheduleId, $interval]) {
            if ($exceptScheduleId === null || $scheduleId !== $exceptScheduleId) {
                $intervals[] = $interval;
            }
        }

        return $intervals;
    }

    /** @param array{int, int} $interval */
    private static function slotKey(int $scheduleId, array $interval): string
    {
        return $scheduleId.'|'.$interval[0].'|'.$interval[1];
    }

    /** @return array{int, int} */
    private static function interval(string $startsAtUtc, string $endsAtUtc): array
    {
        return [CarbonImmutable::parse($startsAtUtc, 'UTC')->getTimestamp(), CarbonImmutable::parse($endsAtUtc, 'UTC')->getTimestamp()];
    }
}
