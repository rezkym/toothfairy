<?php

namespace App\Support;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Sesi tersimpan satu dokter di semua cabang, dibaca dengan satu query untuk dibandingkan dengan slot jadwal. Pemanggil wajib sudah
 * mengunci baris dokter (domains/03-schedule-sessions/data.md §3).
 */
final class DoctorStoredSessions
{
    /** @var array<string, true> kunci slot yang sudah pernah terbit */
    private array $issuedSlots = [];

    /** @var list<array{int|null, array{int, int}, int}> id jadwal asal, interval, dan id cabang sesi yang tidak Dibatalkan */
    private array $active = [];

    /** @param iterable<stdClass> $rows */
    private function __construct(iterable $rows, ?int $exceptSessionId)
    {
        foreach ($rows as $row) {
            $scheduleId = $row->practice_schedule_id === null ? null : (int) $row->practice_schedule_id;
            if ($scheduleId !== null && $row->issued_starts_at !== null) {
                $this->issuedSlots[self::slotKey($scheduleId, self::interval($row->issued_starts_at, $row->issued_ends_at))] = true;
            }
            if ($row->state !== SessionState::Cancelled->value && (int) $row->id !== $exceptSessionId) {
                $this->active[] = [$scheduleId, self::interval($row->starts_at, $row->ends_at), (int) $row->branch_id];
            }
        }
    }

    /**
     * Sesi yang jamnya atau slot asalnya berakhir sesudah `$endingAfter`: sesi yang dimajukan dan sudah selesai tetap mengingat slot asal
     * yang masih mendatang.
     *
     * @param  int|null  $exceptSessionId  sesi yang sedang diubah: jamnya tidak dihitung, slot asalnya tetap dianggap sudah terbit
     */
    public static function forDoctor(int $doctorId, CarbonImmutable $endingAfter, ?int $exceptSessionId = null): self
    {
        return new self(self::rows([$doctorId], $endingAfter), $exceptSessionId);
    }

    /**
     * Satu query untuk banyak dokter (jumlah query tidak ikut bertambah), satu pembaca per dokter, juga bagi dokter tanpa sesi.
     *
     * @param  list<int>  $doctorIds
     * @return array<int, self>
     */
    public static function forDoctors(array $doctorIds, CarbonImmutable $endingAfter): array
    {
        $rows = self::rows($doctorIds, $endingAfter)->groupBy('doctor_id');
        $stored = [];
        foreach ($doctorIds as $doctorId) {
            $stored[$doctorId] = new self($rows->get($doctorId, []), null);
        }

        return $stored;
    }

    /**
     * @param  list<int>  $doctorIds
     * @return Collection<int, stdClass>
     */
    private static function rows(array $doctorIds, CarbonImmutable $endingAfter): Collection
    {
        return AppointmentSession::query()->whereIn('doctor_id', $doctorIds)
            ->where(fn (Builder $query) => $query->where('ends_at', '>', $endingAfter)->orWhere('issued_ends_at', '>', $endingAfter))
            ->toBase()->get(['id', 'doctor_id', 'branch_id', 'practice_schedule_id', 'starts_at', 'ends_at', 'issued_starts_at', 'issued_ends_at', 'state']);
    }

    /** Satu-satunya syarat "slot sudah pernah terbit": ada sesi, status apa pun, yang mengingat slot jadwal itu (jam mulai dan selesai saat terbit). */
    public function hasIssued(ScheduleSlot $slot): bool
    {
        return isset($this->issuedSlots[self::slotKey($slot->practiceScheduleId, $slot->interval())]);
    }

    /**
     * Slot yang belum pernah terbit.
     *
     * @param  list<ScheduleSlot>  $slots
     * @return list<ScheduleSlot>
     */
    public function unissuedSlots(array $slots): array
    {
        return array_values(array_filter($slots, fn (ScheduleSlot $slot): bool => ! $this->hasIssued($slot)));
    }

    /**
     * Slot yang benar-benar masih akan terbit: belum pernah terbit dan tidak akan dilewati generator karena sesi tersimpan.
     *
     * @param  list<ScheduleSlot>  $slots
     * @return list<ScheduleSlot>
     */
    public function pendingSlots(array $slots): array
    {
        $occupied = new OccupiedTimes($this->activeIntervals());

        return array_values(array_filter($this->unissuedSlots($slots), fn (ScheduleSlot $slot): bool => ! $slot->overlaps($occupied)));
    }

    /**
     * Jam sesi yang tidak Dibatalkan; `$exceptScheduleId` mengecualikan sesi yang terbit dari jadwal itu, `$branchId` membatasi ke satu cabang.
     *
     * @return list<array{int, int}>
     */
    public function activeIntervals(?int $exceptScheduleId = null, ?int $branchId = null): array
    {
        $intervals = [];
        foreach ($this->active as [$scheduleId, $interval, $sessionBranchId]) {
            if (($exceptScheduleId === null || $scheduleId !== $exceptScheduleId) && ($branchId === null || $sessionBranchId === $branchId)) {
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
