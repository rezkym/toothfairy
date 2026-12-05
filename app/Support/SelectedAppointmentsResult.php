<?php

namespace App\Support;

use App\Enums\SelectedAppointmentOutcome;

/** Hasil aksi massal pendaftaran terpilih: satu baris per id, dirangkum menjadi pesan toast [D-271 butir 2]. */
readonly class SelectedAppointmentsResult
{
    /** @param list<array{id: int, outcome: SelectedAppointmentOutcome, reason: string|null}> $rows */
    public function __construct(public array $rows) {}

    public function processedCount(): int
    {
        return $this->countOutcome(SelectedAppointmentOutcome::Processed);
    }

    public function skippedCount(): int
    {
        return $this->countOutcome(SelectedAppointmentOutcome::Skipped);
    }

    /**
     * Alasan baris yang dilewati, dikelompokkan per teks menurut urutan kemunculan.
     *
     * @return array<string, int>
     */
    public function skipReasons(): array
    {
        $reasons = [];
        foreach ($this->rows as $row) {
            if ($row['outcome'] === SelectedAppointmentOutcome::Skipped) {
                $reasons[$row['reason']] = ($reasons[$row['reason']] ?? 0) + 1;
            }
        }

        return $reasons;
    }

    /**
     * Toast ringkasan. `$messageGroup` = kelompok terjemahan dengan kunci `all`, `some`, dan `none`.
     *
     * @return array{type: string, message: string}
     */
    public function toast(string $messageGroup): array
    {
        $processed = $this->processedCount();
        if ($this->skippedCount() === 0) {
            return ['type' => 'success', 'message' => trans("$messageGroup.all", ['processed' => $processed])];
        }

        $reasons = collect($this->skipReasons())->map(fn (int $count, string $reason): string => "$reason ($count)")->implode('; ');

        return ['type' => 'warning', 'message' => trans($processed > 0 ? "$messageGroup.some" : "$messageGroup.none", [
            'processed' => $processed, 'skipped' => $this->skippedCount(), 'reasons' => $reasons,
        ])];
    }

    private function countOutcome(SelectedAppointmentOutcome $outcome): int
    {
        return count(array_filter($this->rows, fn (array $row): bool => $row['outcome'] === $outcome));
    }
}
