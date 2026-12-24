<?php

namespace App\Support\Audit;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;

/**
 * Satu sumber aturan masa simpan catatan audit per kelompok [D-451, D-602; domains/10-reports-audit/spec.md §4.4 dan §6.1].
 * Empat kelompok terkunci selamanya; dua belas kelompok lain dapat diatur (1, 2, 3, 5, 10 tahun atau Selamanya), bawaan 1 tahun.
 * Bentuk simpan: satu baris `system_settings` (`audit_retention`) berisi peta `log_name` atau `whatsapp-deliveries` → `1|2|3|5|10|null`
 * (`null` = Selamanya). Kunci `whatsapp-deliveries` mengatur catatan pengiriman WhatsApp, bukan kelompok audit [D-825].
 */
final class AuditRetention
{
    /** Kelompok terkunci: masa simpan Selamanya, tidak dapat diatur, tidak pernah dibersihkan. */
    public const LOCKED = ['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings'];

    /** Kelompok yang masa simpannya dapat diatur. */
    public const CONFIGURABLE = [
        'auth', 'access', 'schedules', 'doctor-settings', 'appointments', 'patients',
        'branches', 'tooth-conditions', 'treatments', 'consents', 'whatsapp', 'reports',
    ];

    /**
     * Kunci peta untuk masa simpan catatan pengiriman WhatsApp (tabel `whatsapp_delivery_attempts`). Bukan kelompok audit: tidak
     * ada di `groups()`, sehingga `activitylog:clean` dan filter Jenis log tidak berubah [D-825; domains/10-reports-audit/spec.md §4.4].
     */
    public const WHATSAPP_DELIVERIES = 'whatsapp-deliveries';

    /** Semua kunci peta yang masa simpannya dapat diatur: dua belas kelompok audit dan catatan pengiriman WhatsApp. */
    public const ADJUSTABLE = [...self::CONFIGURABLE, self::WHATSAPP_DELIVERIES];

    /** Pilihan masa simpan dalam tahun (urut naik); pilihan keenam adalah Selamanya. */
    public const YEARS = [1, 2, 3, 5, 10];

    /** Nilai pilihan Selamanya pada permintaan dan audit; penyimpanan memakai `null`. */
    public const FOREVER = 'forever';

    public const DEFAULT_YEARS = 1;

    public const DAYS_PER_YEAR = 365;

    /**
     * Semua 16 kelompok, berurutan seperti spec 10 §6.1.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        return [...self::LOCKED, ...self::CONFIGURABLE];
    }

    /**
     * Baris masa simpan di layar Pengaturan sistem: 16 kelompok audit, lalu Pengiriman WhatsApp [D-826].
     *
     * @return list<string>
     */
    public static function rows(): array
    {
        return [...self::groups(), self::WHATSAPP_DELIVERIES];
    }

    /** Nama baris di layar dan di toast: Pengiriman WhatsApp atau label kelompok audit. */
    public static function rowLabel(string $key): string
    {
        return $key === self::WHATSAPP_DELIVERIES
            ? trans('system-settings.whatsapp_deliveries_label')
            : trans("audit-log.logs.{$key}");
    }

    public static function days(int $years): int
    {
        return $years * self::DAYS_PER_YEAR;
    }

    /**
     * Peta tersimpan hanya untuk kunci yang dapat diatur; nilai di luar pilihan dianggap tidak ada (bawaan).
     *
     * @return array<string, int|null>
     */
    public static function stored(): array
    {
        return self::fromValue(SystemSetting::query()->find(SystemSettingKey::AuditRetention->value)?->value);
    }

    /**
     * Peta dari nilai baris `audit_retention` yang sudah dibaca (mis. baris yang dikunci): hanya kunci yang dapat diatur
     * dengan nilai pilihan sah atau `null`; selain itu dianggap belum tersimpan.
     *
     * @return array<string, int|null>
     */
    public static function fromValue(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $map = [];
        foreach (self::ADJUSTABLE as $logName) {
            if (array_key_exists($logName, $value) && ($value[$logName] === null || in_array($value[$logName], self::YEARS, true))) {
                $map[$logName] = $value[$logName];
            }
        }

        return $map;
    }

    /**
     * Masa simpan satu kunci yang dapat diatur: tahun, atau `null` untuk Selamanya; kunci yang belum tersimpan = bawaan.
     *
     * @param  array<string, int|null>  $map
     */
    public static function yearsIn(array $map, string $logName): ?int
    {
        return array_key_exists($logName, $map) ? $map[$logName] : self::DEFAULT_YEARS;
    }

    /** Bentuk audit dan prop: tahun apa adanya, `null` menjadi `forever`. */
    public static function label(?int $years): int|string
    {
        return $years ?? self::FOREVER;
    }
}
