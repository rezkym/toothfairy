<?php

namespace App\Actions\Admin;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Audit\AuditRetention;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Simpan masa simpan satu kelompok catatan audit atau catatan pengiriman WhatsApp (`whatsapp-deliveries`) [D-602, D-603, D-825;
 * domains/10-reports-audit/spec.md §4.4]. Hanya mencatat pengaturan; penghapusan terjadi di pembersihan harian. `$years` null = Selamanya; memperpendek wajib `$confirmShorten`.
 */
class UpdateAuditRetention
{
    public function handle(string $logName, ?int $years, bool $confirmShorten, User $actor): void
    {
        DB::transaction(function () use ($logName, $years, $confirmShorten, $actor): void {
            // Nilai sama dengan yang berlaku (termasuk bawaan 1 tahun): tidak menulis apa pun, baris pun tidak dibuat.
            if ($years === AuditRetention::yearsIn(AuditRetention::stored(), $logName)) {
                return;
            }

            SystemSetting::query()->insertOrIgnore([
                'key' => SystemSettingKey::AuditRetention->value, 'value' => '{}', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $setting = SystemSetting::query()->lockForUpdate()->findOrFail(SystemSettingKey::AuditRetention->value);
            // Nilai lama dari baris terkunci: SELECT biasa memakai snapshot transaksi yang bisa basi (D-603).
            $before = AuditRetention::yearsIn(AuditRetention::fromValue($setting->value), $logName);
            if ($before === $years) {
                return;
            }

            if (! $confirmShorten && $this->isShorter($years, $before)) {
                throw ValidationException::withMessages(['confirm_shorten' => trans('system-settings.audit_retention.confirm_shorten')]);
            }

            $setting->update(['value' => [...$setting->value ?? [], $logName => $years], 'updated_by_user_id' => $actor->id]);
            activity('system-settings')->causedBy($actor)->withProperties([
                'key' => SystemSettingKey::AuditRetention->value, 'log_name' => $logName,
                'before' => ['retention' => AuditRetention::label($before)], 'after' => ['retention' => AuditRetention::label($years)],
            ])->log('update_audit_retention');
        });
    }

    /** Selamanya (`null`) adalah yang terpanjang. */
    private function isShorter(?int $new, ?int $current): bool
    {
        return $new !== null && ($current === null || $new < $current);
    }
}
