<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use Carbon\CarbonImmutable;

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

    /** @param int|null $exceptSessionId sesi yang sedang diubah: jamnya tidak dihitung, slot asalnya tetap dianggap sudah terbit */
    public function __construct(int $doctorId, CarbonImmutable $endingAfter, ?int $exceptSessionId = null)
    {
        $rows = AppointmentSession::query()->where('doctor_id', $doctorId)->where('ends_at', '>', $endingAfter)
            ->toBase()->get(['id', 'practice_schedule_id', 'starts_at', 'ends_at', 'state']);
        foreach ($rows as $row) {
            $interval = [self::timestamp($row->starts_at), self::timestamp($row->ends_at)];
            $scheduleId = $row->practice_schedule_id === null ? null : (int) $row->practice_schedule_id;
            if ($scheduleId !== null) {
                $this->issuedSlots[self::slotKey($scheduleId, $interval)] = true;
            }
            if ($row->state !== SessionState::Cancelled->value && (int) $row->id !== $exceptSessionId) {
                $this->active[] = [$scheduleId, $interval];
            }
        }
    }

    /** Satu-satunya syarat "slot sudah pernah terbit": ada sesi, status apa pun, dari jadwal itu dengan jam mulai dan selesai yang sama. */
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

    private static function timestamp(string $utc): int
    {
        return CarbonImmutable::parse($utc, 'UTC')->getTimestamp();
    }
}
