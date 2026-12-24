<?php

use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Prop `auditRetention` di GET admin/settings (PK-16a). Harapan dari domains/11-admin-settings/spec.md §4.B.3 + backend.md §2.B,
| domains/10-reports-audit/spec.md §4.4 + §6.1, D-602 (peta tersimpan), D-604 (bentuk prop): 16 kelompok berurutan sesuai §6.1
| ditambah baris ke-17 "Pengiriman WhatsApp" (PK-44.13, D-825, D-826), empat terkunci (selamanya), dua belas kelompok dan satu baris
| Pengiriman WhatsApp yang dapat diatur dengan `estimates` = pilihan yang LEBIH PENDEK dari nilai sekarang → jumlah catatan yang lebih
| tua dari batas pilihan, jumlah query tetap, lewat Resource whitelist.
*/

const AUDIT_RETENTION_ORDER = [
    'medical-records', 'medical-files', 'medical-edit-rights', 'system-settings',
    'auth', 'access', 'schedules', 'doctor-settings', 'appointments', 'patients', 'branches', 'tooth-conditions', 'treatments', 'consents', 'whatsapp', 'reports',
    'whatsapp-deliveries',
];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC'));
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

function retentionProp(): array
{
    return collect(test()->actingAs(test()->admin)->get('/admin/settings')->assertOk()->inertiaProps('auditRetention'))->keyBy('log_name')->all();
}

/** Satu catatan pengiriman WhatsApp berumur `$days` hari (+ `$extraSeconds` detik); tanpa tantangan OTP, seperti baris dari laporan layanan. */
function deliveryAttemptRow(int $days, int $extraSeconds = 0, string $kind = 'otp', ?string $requestId = null): void
{
    $at = now()->subDays($days)->subSeconds($extraSeconds);
    DB::table('whatsapp_delivery_attempts')->insert([
        'otp_challenge_id' => null, 'kind' => $kind, 'sender' => 'main', 'destination_masked' => '0812••••7890',
        'request_id' => $requestId ?? (string) Str::uuid(), 'attempt_number' => 1, 'delivery_state' => 'accepted_by_client',
        'created_at' => $at, 'updated_at' => $at,
    ]);
}

function retentionLogRow(string $logName, int $days, int $extraSeconds = 0): void
{
    $at = now()->subDays($days)->subSeconds($extraSeconds);
    DB::table('activity_log')->insert(['log_name' => $logName, 'description' => 'contoh', 'created_at' => $at, 'updated_at' => $at]);
}

it('D-604, D-826: 17 baris berurutan (16 kelompok sesuai domains/10-reports-audit/spec.md §6.1, lalu Pengiriman WhatsApp); empat terkunci selamanya tanpa estimates; label dari audit-log.logs', function () {
    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')->has('auditRetention', 17)
        ->where('auditRetention', fn ($rows) => collect($rows)->pluck('log_name')->all() === AUDIT_RETENTION_ORDER));

    $rows = retentionProp();
    foreach (['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings'] as $locked) {
        expect($rows[$locked])->toBe(['log_name' => $locked, 'label' => trans("audit-log.logs.{$locked}"), 'locked' => true, 'retention' => 'forever']);
    }
    expect($rows['medical-edit-rights']['label'])->toBe('Hak ubah rekam medis')->and($rows['system-settings']['label'])->toBe('Pengaturan sistem');
    foreach (array_slice(AUDIT_RETENTION_ORDER, 4, 12) as $logName) {
        expect($rows[$logName])->toHaveKeys(['log_name', 'label', 'locked', 'retention', 'estimates'])
            ->and($rows[$logName]['locked'])->toBeFalse()->and($rows[$logName]['label'])->toBe(trans("audit-log.logs.{$logName}"));
    }
});

it('D-826, PK-44.13, kasus 3: tanpa baris audit_retention baris ke-17 = {whatsapp-deliveries, "Pengiriman WhatsApp", tidak terkunci, 1 tahun, estimates kosong}', function () {
    expect(retentionProp()['whatsapp-deliveries'])->toBe([
        'log_name' => 'whatsapp-deliveries', 'label' => 'Pengiriman WhatsApp', 'locked' => false, 'retention' => 1, 'estimates' => [],
    ]);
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

it('D-826, D-825, PK-44.13, kasus 4 dan 5: nilai tersimpan whatsapp-deliveries dibaca (2 tahun, Selamanya = forever); nilai tidak sah (4, "x") dianggap bawaan 1 tahun', function (mixed $stored, int|string $expected) {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['whatsapp-deliveries' => $stored, 'auth' => 3]]);

    $rows = retentionProp();

    expect($rows['whatsapp-deliveries']['retention'])->toBe($expected)->and($rows['auth']['retention'])->toBe(3);
})->with([
    '2 tahun' => [2, 2],
    '10 tahun' => [10, 10],
    'selamanya' => [null, 'forever'],
    'angka di luar pilihan' => [4, 1],
    'teks' => ['x', 1],
]);

it('D-826, D-604, PK-44.13, kasus 1 dan 6: estimates Pengiriman WhatsApp menghitung catatan lebih tua dari batas pilihan (tepat batas tidak), jenis otp dan notification sama-sama', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['whatsapp-deliveries' => 5]]);
    // Tepat 365 hari tidak lebih tua dari 1 tahun; satu detik lebih tua dihitung. Dua jenis pesan dihitung.
    deliveryAttemptRow(365);
    deliveryAttemptRow(365, 1);
    deliveryAttemptRow(365, 1, 'notification');
    deliveryAttemptRow(2 * 365, 1, 'notification');
    deliveryAttemptRow(2 * 365);
    deliveryAttemptRow(3 * 365, 1);
    deliveryAttemptRow(6 * 365);
    deliveryAttemptRow(100);

    // 5 tahun: pilihan lebih pendek 1, 2, 3. Lebih tua dari 1 tahun: 6; dari 2 tahun: 3; dari 3 tahun: 2.
    expect(retentionProp()['whatsapp-deliveries']['estimates'])->toBe([1 => 6, 2 => 3, 3 => 2]);
});

it('D-826, PK-44.13, kasus 2: tabel catatan pengiriman kosong → estimates bernilai 0 untuk setiap pilihan yang lebih pendek', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['whatsapp-deliveries' => 3]]);

    expect(retentionProp()['whatsapp-deliveries']['estimates'])->toBe([1 => 0, 2 => 0]);
});

it('D-826, PK-44.13, kasus 4: Selamanya → estimates memuat kelima pilihan', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['whatsapp-deliveries' => null]]);
    deliveryAttemptRow(10 * 365, 1);
    deliveryAttemptRow(20 * 365);

    expect(retentionProp()['whatsapp-deliveries']['estimates'])->toBe([1 => 2, 2 => 2, 3 => 2, 5 => 2, 10 => 2]);
});

it('D-826, D-825, PK-44.13, kasus 7: catatan aktivitas kelompok whatsapp tidak dihitung di Pengiriman WhatsApp, dan catatan pengiriman tidak dihitung di kelompok whatsapp', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['whatsapp-deliveries' => 2, 'whatsapp' => 2]]);
    retentionLogRow('whatsapp', 400);
    retentionLogRow('whatsapp', 500);
    retentionLogRow('whatsapp', 600);
    deliveryAttemptRow(400);

    $rows = retentionProp();

    expect($rows['whatsapp']['estimates'])->toBe([1 => 3])
        ->and($rows['whatsapp-deliveries']['estimates'])->toBe([1 => 1]);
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
    foreach ([100, 400, 800, 1500, 2500, 4000] as $days) {
        deliveryAttemptRow($days);
        deliveryAttemptRow($days, kind: 'notification');
    }

    expect($count())->toBe($empty);
});

it('D-604: prop hanya memuat bidang whitelist; tak ada bidang mentah (updated_by_user_id, value) dan prop kuota per cabang tidak tercampur', function () {
    SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => ['auth' => 3], 'updated_by_user_id' => $this->admin->id]);

    $this->actingAs($this->admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->missing('systemSettings')->where('sessionQuotas', [])
        ->where('auditRetention', fn ($rows) => collect($rows)->every(fn ($row) => array_diff(array_keys((array) $row), ['log_name', 'label', 'locked', 'retention', 'estimates']) === [])
            && json_encode($rows) !== false && ! str_contains(json_encode($rows), 'updated_by_user_id')));
});

it('D-604: prop auditRetention hanya untuk Superadmin pemegang settings.manage (halaman tetap 403 bagi yang lain)', function () {
    foreach (['admin', 'doctor', 'patient'] as $role) {
        $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole($role))->get('/admin/settings')->assertForbidden();
    }
});
