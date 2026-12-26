<?php

namespace Database\Seeders\NearNow;

use App\Models\Branch;
use App\Models\Doctor;
use App\Support\BranchOpening;
use App\Support\BranchOpeningHours;
use Carbon\CarbonImmutable;

/**
 * Pola jadwal mingguan data demo [D-393 butir 4]: 1 sesi = 1 pasien (60 menit, kapasitas 1), dokter 1–5 sesi per hari, hari libur,
 * dan jam praktik berbeda (pagi, sore, atau keduanya). Hanya data demo; aturan aplikasi tentang jumlah sesi dan kuota tidak berubah.
 */
class NearNowWeekPattern
{
    /** D-235: hari ini ditambah enam hari berikutnya; hari ke-7 memakai hari ISO yang sama dengan hari ini. */
    public const WEEK_DAYS_AHEAD = 6;

    public const SESSION_MINUTES = 60;

    public const CAPACITY = 1;

    /** Hari ini: blok dekat jam sekarang sebanyak batas sesi harian demo (D-393: maksimal 5 per hari). */
    public const TODAY_SESSION_COUNT = 5;

    /**
     * Profil dipilih dari `doctor_id % 3` agar stabil antar jalan; per hari ISO daftar blok [jam mulai lokal, jumlah sesi]; kosong = libur.
     *
     * @var list<array{label: string, days: array<int, list<array{string, int}>>}>
     */
    private const PROFILES = [
        ['label' => 'pagi', 'days' => [1 => [['08:00', 3]], 2 => [['08:00', 5]], 3 => [['08:00', 2]], 4 => [['08:00', 4]], 5 => [['08:00', 1]], 6 => [], 7 => []]],
        ['label' => 'sore', 'days' => [1 => [['15:00', 2]], 2 => [], 3 => [['15:00', 4]], 4 => [['15:00', 3]], 5 => [['15:00', 5]], 6 => [['15:00', 1]], 7 => []]],
        ['label' => 'pagi dan sore', 'days' => [1 => [['09:00', 2], ['16:00', 2]], 2 => [['09:00', 1], ['16:00', 2]], 3 => [], 4 => [['09:00', 3], ['16:00', 1]], 5 => [['09:00', 2]], 6 => [['09:00', 1], ['16:00', 1]], 7 => []]],
    ];

    public function __construct(private readonly BranchOpeningHours $hours) {}

    /**
     * @param  list<list<array{CarbonImmutable, CarbonImmutable}>>  $blocks
     * @return list<list<array{CarbonImmutable, CarbonImmutable}>>
     */
    public function within(array $blocks, BranchOpening $opening): array
    {
        $filtered = [];
        foreach ($blocks as $block) {
            $slots = array_filter($block, fn (array $slot): bool => $opening->contains($slot[0]->format('H:i'), $slot[1]->format('H:i')));
            if ($slots !== []) {
                $filtered[] = array_values($slots);
            }
        }

        return $filtered;
    }

    /** @return list<array{weekly: list<array{CarbonImmutable, CarbonImmutable}>, available: non-empty-list<array{CarbonImmutable, CarbonImmutable}>}> */
    public function historyBlocks(Doctor $doctor, Branch $branch, CarbonImmutable $date): array
    {
        $weekly = $this->within($this->blocks($doctor, $date), $this->hours->weeklyForDay($branch, $date->dayOfWeekIso));

        $opening = $this->hours->forDate($branch, $date);
        $blocks = [];
        foreach ($weekly as $block) {
            $available = $this->within([$block], $opening)[0] ?? [];
            if ($available !== []) {
                $blocks[] = ['weekly' => $block, 'available' => $available];
            }
        }

        return $blocks;
    }

    public function label(Doctor $doctor): string
    {
        return $this->profile($doctor)['label'];
    }

    /**
     * Blok slot pola pada tanggal lokal `$date` (satu blok = satu jadwal praktik); daftar kosong = hari libur.
     *
     * @return list<list<array{CarbonImmutable, CarbonImmutable}>>
     */
    public function blocks(Doctor $doctor, CarbonImmutable $date): array
    {
        return array_map(fn (array $block): array => $this->consecutiveSlots($date->setTimeFromTimeString($block[0]), $block[1]),
            $this->profile($doctor)['days'][$date->dayOfWeekIso]);
    }

    /**
     * Slot hari ini mulai jam lokal sekarang dibulatkan turun atau jam buka tanggal itu bila lebih akhir; slot yang berakhir di luar tanggal hari ini
     * (termasuk tepat 00:00 besok) dibuang beserta slot sesudahnya.
     *
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    public function nearNowSlots(CarbonImmutable $nowLocal, BranchOpening $opening): array
    {
        $first = $nowLocal->startOfHour();
        if ($opening->opensAt !== null && $opening->opensAt > $first->format('H:i')) {
            $first = $first->setTimeFromTimeString($opening->opensAt);
        }

        return array_values(array_filter($this->consecutiveSlots($first, self::TODAY_SESSION_COUNT),
            fn (array $slot): bool => $slot[1]->toDateString() === $first->toDateString()));
    }

    /** @return list<array{CarbonImmutable, CarbonImmutable}> */
    private function consecutiveSlots(CarbonImmutable $start, int $count): array
    {
        return array_map(fn (int $index): array => [
            $start->addMinutes(self::SESSION_MINUTES * $index),
            $start->addMinutes(self::SESSION_MINUTES * ($index + 1)),
        ], range(0, $count - 1));
    }

    /** @return array{label: string, days: array<int, list<array{string, int}>>} */
    private function profile(Doctor $doctor): array
    {
        return self::PROFILES[$doctor->id % count(self::PROFILES)];
    }
}
