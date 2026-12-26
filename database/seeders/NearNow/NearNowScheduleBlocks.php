<?php

namespace Database\Seeders\NearNow;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\BranchOpening;
use App\Support\OccupiedTimes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Slot mengikuti jadwal lama, membentuk rentang baru yang bersambung, atau dilewati karena beririsan dengan jadwal lain.
 *
 * @phpstan-type Slot array{CarbonImmutable, CarbonImmutable}
 * @phpstan-type Block array{weekly: non-empty-list<Slot>, available: non-empty-list<Slot>, scheduleId: int|null}
 */
final class NearNowScheduleBlocks
{
    /**
     * Pisahkan pola mingguan sebelum menyaring tanggal agar pengecualian jam buka tidak memotong jadwal.
     *
     * @param  list<list<Slot>>  $weekly
     * @return array{list<Block>, int}
     */
    public function split(Doctor $doctor, Branch $branch, array $weekly, BranchOpening $opening): array
    {
        if ($weekly === []) {
            return [[], 0];
        }
        [$occupied, $owners] = $this->intervals($doctor, $branch, $weekly[0][0][0]);
        $blocks = [];
        $skipped = 0;
        foreach ($weekly as $slots) {
            $group = [];
            $owner = null;
            foreach ($slots as [$start, $end]) {
                $id = $owners[$start->getTimestamp()] ?? null;
                $blocked = $id === null && $occupied->overlaps($start->getTimestamp(), $end->getTimestamp());
                if ($blocked || $id !== $owner) {
                    $this->append($blocks, $group, $owner, $opening);
                    $group = [];
                }
                $owner = $id;
                if ($blocked) {
                    $skipped += (int) $opening->contains($start->format('H:i'), $end->format('H:i'));

                    continue;
                }
                $group[] = [$start, $end];
            }
            $this->append($blocks, $group, $owner, $opening);
        }

        return [$blocks, $skipped];
    }

    /**
     * @param  list<Block>  $blocks
     * @param  list<Slot>  $slots
     */
    private function append(array &$blocks, array $slots, ?int $owner, BranchOpening $opening): void
    {
        $available = array_values(array_filter($slots, fn (array $slot): bool => $opening->contains($slot[0]->format('H:i'), $slot[1]->format('H:i'))));
        if ($slots !== [] && $available !== []) {
            $blocks[] = ['weekly' => $slots, 'available' => $available, 'scheduleId' => $owner];
        }
    }

    /** @return array{OccupiedTimes, array<int, int>} Jam terpakai dan id jadwal untuk awal slot yang persis cocok. */
    private function intervals(Doctor $doctor, Branch $branch, CarbonImmutable $date): array
    {
        $intervals = $owners = [];
        // Jadwal di cabang tujuan juga akan bisa terbit apabila seeder membuat pasangan pilot.
        $schedules = PracticeSchedule::query()->with('branch')->where('doctor_id', $doctor->id)
            ->where(fn (Builder $schedule) => $schedule->issuable()
                ->orWhere(fn (Builder $planned) => $planned->where('branch_id', $branch->id)->where('is_active', true)))
            ->orderBy('id')->get();
        // Selisih zona cabang dapat menggeser hari lokal satu hari ke kedua arah, termasuk di batas pekan.
        foreach ([$date->subDay(), $date, $date->addDay()] as $day) {
            foreach ($schedules->where('day_of_week', $day->dayOfWeekIso) as $schedule) {
                $local = CarbonImmutable::parse($day->toDateString(), $schedule->branch->timezone);
                $start = $local->setTimeFromTimeString($schedule->start_time);
                $end = $local->setTimeFromTimeString($schedule->end_time);
                $intervals[] = [$start->getTimestamp(), $end->getTimestamp()];
                if ($schedule->branch_id !== $branch->id || $schedule->session_duration_minutes !== NearNowWeekPattern::SESSION_MINUTES) {
                    continue;
                }
                for (; $start->addMinutes(NearNowWeekPattern::SESSION_MINUTES) <= $end; $start = $start->addMinutes(NearNowWeekPattern::SESSION_MINUTES)) {
                    $owners[$start->getTimestamp()] ??= $schedule->id;
                }
            }
        }

        return [new OccupiedTimes($intervals), $owners];
    }
}
