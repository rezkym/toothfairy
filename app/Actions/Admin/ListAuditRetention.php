<?php

namespace App\Actions\Admin;

use App\Models\WhatsappDeliveryAttempt;
use App\Support\Audit\AuditRetention;
use Spatie\Activitylog\Models\Activity;

/**
 * Baris masa simpan untuk layar Pengaturan sistem [D-604, D-826; domains/11-admin-settings/backend.md §5.A]: 15 kelompok berurutan seperti
 * domains/10-reports-audit/spec.md §6.1, lalu Pengiriman WhatsApp. Untuk baris yang dapat diatur, `estimates` = pilihan yang LEBIH PENDEK dari nilai sekarang → jumlah
 * catatan baris itu yang lebih tua dari batas pilihan (perkiraan sebelum konfirmasi; tidak menghapus apa pun). Pengiriman WhatsApp menghitung
 * semua jenis catatan `whatsapp_delivery_attempts` menurut `created_at`. Jumlah query tetap: satu agregat per sumber.
 */
class ListAuditRetention
{
    /** @return list<array{log_name: string, locked: bool, retention: int|string, estimates?: array<int, int>}> */
    public function handle(): array
    {
        $map = AuditRetention::stored();
        $counts = $this->olderThanCounts();
        $deliveryCounts = $this->deliveryOlderThanCounts();

        return array_map(function (string $logName) use ($map, $counts, $deliveryCounts): array {
            if (in_array($logName, AuditRetention::LOCKED, true)) {
                return ['log_name' => $logName, 'locked' => true, 'retention' => AuditRetention::FOREVER];
            }

            $rowCounts = $logName === AuditRetention::WHATSAPP_DELIVERIES ? $deliveryCounts : ($counts[$logName] ?? []);
            $years = AuditRetention::yearsIn($map, $logName);
            $shorter = array_filter(AuditRetention::YEARS, fn (int $option): bool => $years === null || $option < $years);

            return [
                'log_name' => $logName, 'locked' => false, 'retention' => AuditRetention::label($years),
                'estimates' => collect($shorter)->mapWithKeys(fn (int $option): array => [$option => $rowCounts[$option] ?? 0])->all(),
            ];
        }, AuditRetention::rows());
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

    /**
     * Jumlah catatan pengiriman WhatsApp (semua jenis) per pilihan tahun yang lebih tua dari batasnya, dalam satu query.
     *
     * @return array<int, int>
     */
    private function deliveryOlderThanCounts(): array
    {
        $selects = [];
        $bindings = [];
        foreach (AuditRetention::YEARS as $years) {
            $selects[] = "COALESCE(SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END), 0) AS older_than_{$years}";
            $bindings[] = now()->subDays(AuditRetention::days($years))->format('Y-m-d H:i:s');
        }

        $row = WhatsappDeliveryAttempt::query()->selectRaw(implode(', ', $selects), $bindings)->toBase()->first();

        return collect(AuditRetention::YEARS)->mapWithKeys(fn (int $years): array => [$years => (int) $row->{"older_than_{$years}"}])->all();
    }
}
