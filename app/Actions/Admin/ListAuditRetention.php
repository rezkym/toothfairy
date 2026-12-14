<?php

namespace App\Actions\Admin;

use App\Support\Audit\AuditRetention;
use Spatie\Activitylog\Models\Activity;

/**
 * Baris masa simpan untuk layar Pengaturan sistem [D-604; domains/11-admin-settings/backend.md §5.B]: 15 kelompok berurutan seperti
 * spec 10 §6.1. Untuk kelompok yang dapat diatur, `estimates` = pilihan yang LEBIH PENDEK dari nilai sekarang → jumlah catatan kelompok
 * itu yang lebih tua dari batas pilihan (perkiraan sebelum konfirmasi; tidak menghapus apa pun). Jumlah query tetap: satu agregat.
 */
class ListAuditRetention
{
    /** @return list<array{log_name: string, locked: bool, retention: int|string, estimates?: array<int, int>}> */
    public function handle(): array
    {
        $map = AuditRetention::stored();
        $counts = $this->olderThanCounts();

        return array_map(function (string $logName) use ($map, $counts): array {
            if (in_array($logName, AuditRetention::LOCKED, true)) {
                return ['log_name' => $logName, 'locked' => true, 'retention' => AuditRetention::FOREVER];
            }

            $years = AuditRetention::yearsIn($map, $logName);
            $shorter = array_filter(AuditRetention::YEARS, fn (int $option): bool => $years === null || $option < $years);

            return [
                'log_name' => $logName, 'locked' => false, 'retention' => AuditRetention::label($years),
                'estimates' => collect($shorter)->mapWithKeys(fn (int $option): array => [$option => $counts[$logName][$option] ?? 0])->all(),
            ];
        }, AuditRetention::groups());
    }

    /**
     * Jumlah catatan per kelompok yang dapat diatur dan per pilihan tahun yang lebih tua dari batasnya, dalam satu query.
     *
     * @return array<string, array<int, int>>
     */
    private function olderThanCounts(): array
    {
        $selects = ['log_name'];
        $bindings = [];
        foreach (AuditRetention::YEARS as $years) {
            $selects[] = "SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) AS older_than_{$years}";
            $bindings[] = now()->subDays(AuditRetention::days($years))->format('Y-m-d H:i:s');
        }

        $counts = [];
        foreach (Activity::query()->selectRaw(implode(', ', $selects), $bindings)->whereIn('log_name', AuditRetention::CONFIGURABLE)->groupBy('log_name')->get() as $row) {
            foreach (AuditRetention::YEARS as $years) {
                $counts[$row->log_name][$years] = (int) $row->getAttribute("older_than_{$years}");
            }
        }

        return $counts;
    }
}
