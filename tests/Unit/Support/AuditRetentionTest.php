<?php

use App\Support\Audit\AuditRetention;
use Tests\TestCase;

uses(TestCase::class);

/*
| Pengurai nilai tersimpan `audit_retention` (D-602; domains/10-reports-audit/spec.md §4.4): hanya kelompok yang dapat diatur
| dengan nilai 1, 2, 3, 5, 10, atau null (Selamanya) yang dipakai; selainnya dianggap belum tersimpan (bawaan 1 tahun).
*/

it('D-602: fromValue menyaring peta tersimpan ke kelompok yang dapat diatur dengan nilai sah', function (mixed $value, array $expected) {
    expect(AuditRetention::fromValue($value))->toBe($expected);
})->with([
    'bukan larik' => [null, []],
    'teks' => ['auth', []],
    'peta kosong' => [[], []],
    'nilai sah' => [['auth' => 3, 'access' => null, 'reports' => 10], ['auth' => 3, 'access' => null, 'reports' => 10]],
    'kelompok terkunci diabaikan' => [['medical-records' => 3, 'auth' => 2], ['auth' => 2]],
    'kelompok tak dikenal diabaikan' => [['lain' => 3], []],
    'nilai di luar pilihan diabaikan' => [['auth' => 4, 'access' => '3', 'reports' => 0, 'patients' => true], []],
]);

it('D-602: yearsIn memberi bawaan 1 tahun untuk kelompok yang belum tersimpan dan Selamanya untuk null', function () {
    expect(AuditRetention::yearsIn([], 'auth'))->toBe(1)
        ->and(AuditRetention::yearsIn(['auth' => null], 'auth'))->toBeNull()
        ->and(AuditRetention::yearsIn(['auth' => 5], 'auth'))->toBe(5);
});

it('D-825, D-826, PK-44.13: rows() = 16 kelompok berurutan + whatsapp-deliveries sebagai baris ke-17 (domains/10-reports-audit/spec.md §4.4, §6.1; domains/11-admin-settings/backend.md §5.A)', function () {
    expect(AuditRetention::rows())->toBe([
        'medical-records', 'medical-files', 'medical-edit-rights', 'system-settings',
        'auth', 'access', 'schedules', 'doctor-settings', 'appointments', 'patients', 'branches', 'tooth-conditions', 'treatments', 'consents', 'whatsapp', 'reports',
        'whatsapp-deliveries',
    ]);
});

it('D-825, PK-44.13: ADJUSTABLE = dua belas kelompok + whatsapp-deliveries, sedangkan groups(), CONFIGURABLE, dan LOCKED tidak berubah (domains/10-reports-audit/spec.md §4.4)', function () {
    expect(AuditRetention::WHATSAPP_DELIVERIES)->toBe('whatsapp-deliveries')
        ->and(AuditRetention::ADJUSTABLE)->toBe([...AuditRetention::CONFIGURABLE, 'whatsapp-deliveries'])
        ->and(AuditRetention::ADJUSTABLE)->toHaveCount(13)
        ->and(AuditRetention::groups())->toHaveCount(16)->not->toContain('whatsapp-deliveries')
        ->and(AuditRetention::CONFIGURABLE)->toHaveCount(12)->not->toContain('whatsapp-deliveries')
        ->and(AuditRetention::LOCKED)->not->toContain('whatsapp-deliveries');
});

it('D-825, D-602, PK-44.13: fromValue membaca whatsapp-deliveries bernilai sah (1, 2, 3, 5, 10, null) dan membuang nilai tidak sah (domains/11-admin-settings/data.md §1.A)', function (mixed $value, array $expected) {
    expect(AuditRetention::fromValue($value))->toBe($expected);
})->with([
    'sah 1' => [['whatsapp-deliveries' => 1], ['whatsapp-deliveries' => 1]],
    'sah 2' => [['whatsapp-deliveries' => 2], ['whatsapp-deliveries' => 2]],
    'sah 3' => [['whatsapp-deliveries' => 3], ['whatsapp-deliveries' => 3]],
    'sah 5' => [['whatsapp-deliveries' => 5], ['whatsapp-deliveries' => 5]],
    'sah 10' => [['whatsapp-deliveries' => 10], ['whatsapp-deliveries' => 10]],
    'selamanya' => [['whatsapp-deliveries' => null], ['whatsapp-deliveries' => null]],
    'bersama kelompok lain' => [['auth' => 3, 'whatsapp-deliveries' => 5], ['auth' => 3, 'whatsapp-deliveries' => 5]],
    'angka di luar pilihan' => [['whatsapp-deliveries' => 4], []],
    'teks' => [['whatsapp-deliveries' => 'x'], []],
    'boolean' => [['whatsapp-deliveries' => true], []],
    'teks angka' => [['whatsapp-deliveries' => '2'], []],
]);

it('D-825, PK-44.13: yearsIn memberi bawaan 1 tahun untuk whatsapp-deliveries yang belum tersimpan dan Selamanya untuk null', function () {
    expect(AuditRetention::yearsIn([], AuditRetention::WHATSAPP_DELIVERIES))->toBe(1)
        ->and(AuditRetention::yearsIn(['auth' => 5], AuditRetention::WHATSAPP_DELIVERIES))->toBe(1)
        ->and(AuditRetention::yearsIn(['whatsapp-deliveries' => null], AuditRetention::WHATSAPP_DELIVERIES))->toBeNull()
        ->and(AuditRetention::yearsIn(['whatsapp-deliveries' => 3], AuditRetention::WHATSAPP_DELIVERIES))->toBe(3);
});

it('D-826, PK-44.13: rowLabel whatsapp-deliveries = "Pengiriman WhatsApp" dan kelompok lain memakai label audit-log.logs (domains/11-admin-settings/ui.md §4.A)', function () {
    expect(AuditRetention::rowLabel('whatsapp-deliveries'))->toBe('Pengiriman WhatsApp')
        ->and(AuditRetention::rowLabel('auth'))->toBe('Akun & login')
        ->and(AuditRetention::rowLabel('whatsapp'))->toBe('WhatsApp');
});
