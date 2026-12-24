<?php

namespace App\Support;

use App\Models\OdontogramEntry;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Riwayat satu gigi pasien, satu bagian per permintaan (domains/07-odontogram/spec.md §4.12). Daftar berisi kunjungan yang boleh
 * dibaca (`Visit::toothHistoryReadableBy`) dan punya entri aktif, mulai dari kunjungan terbaca pertama yang mencatat gigi itu.
 */
class ToothHistory
{
    /** Jumlah kunjungan per bagian. */
    public const PAGE_SIZE = 10;

    /**
     * Terbaru dulu (`started_at`, lalu `id`). `before` = kunjungan terakhir bagian sebelumnya, dicari dalam lingkup baca yang sama
     * (tidak ketemu = 404). `unchanged` = isi gigi itu sama persis dengan kunjungan berikutnya di urutan daftar.
     *
     * @return array{rows: list<array{visit: Visit, unchanged: bool}>, next_before: int|null} `visit` memuat `doctor`, `branch`, dan
     *                                                                                        hanya entri aktif gigi itu
     */
    public static function forVisit(Visit $visit, int $tooth, User $viewer, ?int $before): array
    {
        $readable = Visit::query()->where('patient_id', $visit->patient_id)->toothHistoryReadableBy($viewer, $visit);
        $cursor = $before === null ? null : (clone $readable)->findOrFail($before);
        $first = (clone $readable)->whereHas('odontogramEntries', fn (Builder $entries) => $entries->where('tooth_number', $tooth))
            ->orderBy('started_at')->orderBy('id')->first();
        if ($first === null) {
            return ['rows' => [], 'next_before' => null];
        }

        // Satu baris lebih: pembanding `unchanged` baris terakhir dan penanda adanya bagian berikutnya; tidak dikirim.
        $visits = (clone $readable)->whereHas('odontogramEntries')
            ->whereRowValues(['started_at', 'id'], '>=', [$first->started_at, $first->id])
            ->when($cursor !== null, fn (Builder $query) => $query->whereRowValues(['started_at', 'id'], '<', [$cursor->started_at, $cursor->id]))
            ->with(['doctor', 'branch', 'odontogramEntries' => fn ($entries) => $entries->where('tooth_number', $tooth)->with('toothCondition')])
            ->orderByDesc('started_at')->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();

        $contents = $visits->map(fn (Visit $row): array => OdontogramEntries::canonical($row->odontogramEntries
            ->map(fn (OdontogramEntry $entry): array => [
                'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
                'tooth_condition_id' => $entry->tooth_condition_id, 'note' => $entry->note,
            ])->all()))->all();

        $rows = [];
        foreach ($visits->take(self::PAGE_SIZE)->values() as $index => $row) {
            $rows[] = ['visit' => $row, 'unchanged' => isset($contents[$index + 1]) && $contents[$index] === $contents[$index + 1]];
        }

        return [
            'rows' => $rows,
            'next_before' => $visits->count() > self::PAGE_SIZE ? $rows[self::PAGE_SIZE - 1]['visit']->id : null,
        ];
    }
}
