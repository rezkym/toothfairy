<?php

namespace App\Support;

use App\Enums\BranchOpeningState;
use Carbon\CarbonImmutable;

/**
 * Hasil pembacaan jam buka satu cabang pada satu tanggal lokal (atau satu hari mingguan); jam lokal `HH:MM` terisi saat buka, rentang UTC hanya
 * pada pembacaan per tanggal.
 */
final readonly class BranchOpening
{
    public function __construct(
        public BranchOpeningState $state,
        public ?string $opensAt = null,
        public ?string $closesAt = null,
        public ?CarbonImmutable $startsAtUtc = null,
        public ?CarbonImmutable $endsAtUtc = null,
    ) {}

    public function isOpen(): bool
    {
        return $this->state === BranchOpeningState::Open;
    }

    public function isConfigured(): bool
    {
        return $this->state !== BranchOpeningState::NotConfigured;
    }

    /**
     * Satu-satunya rumus "di dalam jam buka" [D-503; domains/03-schedule-sessions/data.md §2]: jam lokal `[mulai, selesai)` di dalam
     * `[buka, tutup]`, yaitu buka <= mulai dan selesai <= tutup. Selesai harus sesudah mulai pada hari yang sama: jam yang melewati tengah
     * malam tidak pernah di dalam jam buka, yang berlaku untuk satu tanggal dan tidak melewati tengah malam.
     *
     * @param  string  $startTime  jam lokal `HH:MM` atau `HH:MM:SS`
     * @param  string  $endTime  jam lokal `HH:MM` atau `HH:MM:SS`
     */
    public function contains(string $startTime, string $endTime): bool
    {
        [$start, $end] = [substr($startTime, 0, 5), substr($endTime, 0, 5)];

        return $this->isOpen() && $this->opensAt <= $start && $start < $end && $end <= $this->closesAt;
    }

    /** Rentang untuk teks petugas, mis. "08.00–16.00" (design/05-ux-writing.md §15). */
    public function range(): string
    {
        return str_replace(':', '.', (string) $this->opensAt).'–'.str_replace(':', '.', (string) $this->closesAt);
    }
}
