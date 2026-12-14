<?php

use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Prop `auditRetention` di GET admin/settings (PK-16a). Harapan dari domains/11-admin-settings/spec.md §4.B.3 + backend.md §2.B,
| domains/10-reports-audit/spec.md §4.4 + §6.1, D-602 (peta tersimpan), D-604 (bentuk prop): 15 baris berurutan sesuai §6.1,
| empat terkunci (selamanya), sebelas yang dapat diatur dengan `estimates` = pilihan yang LEBIH PENDEK dari nilai sekarang →
| jumlah catatan kelompok itu yang lebih tua dari batas pilihan, jumlah query tetap, lewat Resource whitelist.
*/

const AUDIT_RETENTION_ORDER = [
    'medical-records', 'medical-files', 'medical-edit-rights', 'system-settings',
    'auth', 'access', 'schedules', 'doctor-settings', 'appointments', 'patients', 'branches', 'tooth-conditions', 'consents', 'whatsapp', 'reports',
];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC'));
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    SystemSetting::factory()->create(['value' => 5]);
});

function retentionProp(): array
{
    return collect(test()->actingAs(test()->admin)->get('/admin/settings')->assertOk()->inertiaProps('auditRetention'))->keyBy('log_name')->all();
}

function retentionLogRow(string $logName, int $days, int $extraSeconds = 0): void
{
    $at = now()->subDays($days)->subSeconds($extraSeconds);
    DB::table('activity_log')->insert(['log_name' => $logName, 'description' => 'contoh', 'created_at' => $at, 'updated_at' => $at]);
}

it('D-604: 15 baris berurutan sesuai spec 10 §6.1; empat terkunci selamanya tanpa estimates; label dari audit-log.logs', function () {
    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')->has('auditRetention', 15)
        ->where('auditRetention', fn ($rows) => collect($rows)->pluck('log_name')->all() === AUDIT_RETENTION_ORDER));

    $rows = retentionProp();
    foreach (['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings'] as $locked) {
        expect($rows[$locked])->toBe(['log_name' => $locked, 'label' => trans("audit-log.logs.{$locked}"), 'locked' => true, 'retention' => 'forever']);
    }
    expect($rows['medical-edit-rights']['label'])->toBe('Hak ubah rekam medis')->and($rows['system-settings']['label'])->toBe('Pengaturan sistem');
    foreach (array_slice(AUDIT_RETENTION_ORDER, 4) as $logName) {
        expect($rows[$logName])->toHaveKeys(['log_name', 'label', 'locked', 'retention', 'estimates'])
            ->and($rows[$logName]['locked'])->toBeFalse()->and($rows[$logName]['label'])->toBe(trans("audit-log.logs.{$logName}"));
    }
});

it('D-602, D-604: tanpa baris audit_retention semua kelompok yang dapat diatur bernilai bawaan 1 tahun, tanpa estimasi lebih pendek', function () {
    foreach (array_slice(retentionProp(), 4) as $row) {
        expect($row['retention'])->toBe(1)->and($row['estimates'])->toBe([]);
    }
});

it('D-602, D-604: nilai tersimpan dibaca per kelompok (tahun, Selamanya = forever, tak ada di peta = 1)', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['auth' => 3, 'access' => null, 'schedules' => 10]]);

    $rows = retentionProp();

    expect($rows['auth']['retention'])->toBe(3)->and($rows['access']['retention'])->toBe('forever')
        ->and($rows['schedules']['retention'])->toBe(10)->and($rows['reports']['retention'])->toBe(1);
});

it('D-604: estimates = hanya pilihan lebih pendek dari nilai sekarang → jumlah catatan kelompok itu yang lebih tua dari batas pilihan (tepat batas tidak dihitung)', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['auth' => 5, 'access' => null, 'schedules' => 2]]);
    // auth: 1 baris tepat 365 hari (tidak lebih tua dari 1 tahun), 4 baris > 1 tahun, 3 baris > 2 tahun, 2 baris > 3 tahun; kelompok lain tidak ikut.
    retentionLogRow('auth', 365);
    retentionLogRow('auth', 365, 1);
    retentionLogRow('auth', 2 * 365, 1);
    retentionLogRow('auth', 3 * 365, 1);
    retentionLogRow('auth', 6 * 365);
    retentionLogRow('access', 10 * 365, 1);
    retentionLogRow('access', 100);
    retentionLogRow('medical-records', 20000);
    retentionLogRow('reports', 20000);

    $rows = retentionProp();

    // auth bernilai 5 tahun: pilihan lebih pendek = 1, 2, 3 (bukan 5 dan 10).
    expect($rows['auth']['estimates'])->toBe([1 => 4, 2 => 3, 3 => 2])
        // access bernilai Selamanya: semua pilihan (1, 2, 3, 5, 10) lebih pendek.
        ->and($rows['access']['estimates'])->toBe([1 => 1, 2 => 1, 3 => 1, 5 => 1, 10 => 1])
        // schedules bernilai 2 tahun: hanya pilihan 1 tahun, tanpa baris.
        ->and($rows['schedules']['estimates'])->toBe([1 => 0])
        // reports bernilai bawaan 1 tahun: tidak ada pilihan lebih pendek.
        ->and($rows['reports']['estimates'])->toBe([]);
});

it('D-604: jumlah query halaman tetap, tidak tumbuh dengan jumlah baris atau kelompok yang diisi', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => array_fill_keys(array_slice(AUDIT_RETENTION_ORDER, 4), null)]);
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->actingAs(test()->admin)->get('/admin/settings')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $count(); // pemanasan: cache izin dan sesi.
    $empty = $count();

    foreach (AUDIT_RETENTION_ORDER as $logName) {
        foreach ([100, 400, 800, 1500, 2500, 4000] as $days) {
            retentionLogRow($logName, $days);
        }
    }

    expect($count())->toBe($empty);
});

it('D-604: prop hanya memuat bidang whitelist; tak ada bidang mentah (updated_by_user_id, value) dan prop kuota tidak berubah', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['auth' => 3], 'updated_by_user_id' => $this->admin->id]);

    $this->actingAs($this->admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->where('systemSettings', ['default_session_capacity' => 5])
        ->missing('systemSettings.audit_retention')
        ->where('auditRetention', fn ($rows) => collect($rows)->every(fn ($row) => array_diff(array_keys((array) $row), ['log_name', 'label', 'locked', 'retention', 'estimates']) === [])
            && json_encode($rows) !== false && ! str_contains(json_encode($rows), 'updated_by_user_id')));
});

it('D-604: prop auditRetention hanya untuk Superadmin pemegang settings.manage (halaman tetap 403 bagi yang lain)', function () {
    foreach (['admin', 'doctor', 'patient'] as $role) {
        $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole($role))->get('/admin/settings')->assertForbidden();
    }
});
