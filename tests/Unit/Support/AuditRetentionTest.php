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
