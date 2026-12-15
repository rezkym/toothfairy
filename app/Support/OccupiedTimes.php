<?php

namespace App\Support;

/**
 * Kumpulan jam terpakai di memori dan satu-satunya tempat rumus irisan slot lawan slot (domains/03-schedule-sessions/data.md §2): detik
 * UTC, interval setengah terbuka [mulai, selesai), tepat bersambung tidak beririsan. Pasangan SQL-nya `OverlappingSessionTime`.
 */
final class OccupiedTimes
{
    /** @var list<int> jam mulai, urut naik */
    private array $starts = [];

    /** @var list<int> jam selesai terakhir di antara interval pertama sampai indeks itu */
    private array $latestEnds = [];

    /** @param list<array{int, int}> $intervals pasangan detik mulai dan selesai */
    public function __construct(array $intervals)
    {
        sort($intervals);
        $latestEnd = PHP_INT_MIN;
        foreach ($intervals as [$start, $end]) {
            $latestEnd = max($latestEnd, $end);
            $this->starts[] = $start;
            $this->latestEnds[] = $latestEnd;
        }
    }

    /** Pencarian biner: dari semua interval yang mulai sebelum `$end`, adakah yang selesai sesudah `$start`. */
    public function overlaps(int $start, int $end): bool
    {
        [$low, $high] = [0, count($this->starts)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($this->starts[$middle] < $end) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low > 0 && $this->latestEnds[$low - 1] > $start;
    }
}
