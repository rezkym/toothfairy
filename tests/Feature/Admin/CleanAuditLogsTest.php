<?php

use App\Actions\Admin\CleanAuditLogs;
use App\Support\Audit\LogActivityWithBranches;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Spatie\Activitylog\Actions\LogActivityAction;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC'));
});

/** Satu baris `activity_log` berumur `$days` hari (+ `$extraSeconds` detik) pada waktu test yang dibekukan. */
function agedActivityLogRow(?string $logName, int $days, int $extraSeconds = 0): int
{
    $createdAt = now()->subDays($days)->subSeconds($extraSeconds);

    return DB::table('activity_log')->insertGetId([
        'log_name' => $logName,
        'description' => 'contoh',
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
}

// D-451, D-602, 10-reports-audit/tests.md: `system-settings` terkunci selamanya, jadi bukan lagi kelompok yang dibersihkan;
// yang tersisa = dua belas kelompok yang dapat diatur (bawaan 365 hari) + `default` (log_name tak dikenal, tetap 365 hari).
const CLEANABLE_LOG_NAMES = [
    'auth', 'access', 'schedules', 'appointments', 'patients', 'consents', 'reports',
    'tooth-conditions', 'treatments', 'doctor-settings', 'whatsapp', 'branches', 'default',
];

it('OPS-05, D-220 (4): audit log lebih tua dari 365 hari terhapus untuk semua log selain medis', function (string $logName) {
    $old = agedActivityLogRow($logName, 365, 1);
    $older = agedActivityLogRow($logName, 1000);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $old]);
    $this->assertDatabaseMissing('activity_log', ['id' => $older]);
})->with(CLEANABLE_LOG_NAMES);

it('D-220 (4): log_name NULL ikut aturan 365 hari (NOT IN tidak boleh melewatkan NULL)', function () {
    $old = agedActivityLogRow(null, 366);
    $recent = agedActivityLogRow(null, 10);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $old]);
    $this->assertDatabaseHas('activity_log', ['id' => $recent]);
});

it('D-220 (4): tepat di batas 365 hari dan yang lebih baru tetap disimpan', function () {
    $atCutoff = agedActivityLogRow('auth', 365);
    $newer = agedActivityLogRow('auth', 364);
    $today = agedActivityLogRow('appointments', 0);
    $tooOld = agedActivityLogRow('auth', 365, 1);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseHas('activity_log', ['id' => $atCutoff]);
    $this->assertDatabaseHas('activity_log', ['id' => $newer]);
    $this->assertDatabaseHas('activity_log', ['id' => $today]);
    $this->assertDatabaseMissing('activity_log', ['id' => $tooOld]);
});

it('D-220 (4): log medical-records dan medical-files tetap disimpan selamanya', function (string $logName, int $days) {
    $id = agedActivityLogRow($logName, $days);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseHas('activity_log', ['id' => $id]);
})->with(['medical-records', 'medical-files'])->with([366, 1100, 5000]);

it('D-451, D-602: daftar kelompok terkunci (tidak pernah dibersihkan) satu tempat, empat kelompok', function () {
    expect(CleanAuditLogs::RETAINED_LOG_NAMES)->toBe(['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings']);
});

it('D-220 (4): activitylog:clean manual selalu mengecualikan log medis, dengan argumen log maupun --days', function () {
    $medicalRecords = agedActivityLogRow('medical-records', 400);
    $medicalFiles = agedActivityLogRow('medical-files', 400);
    $auth = agedActivityLogRow('auth', 400);
    $appointments = agedActivityLogRow('appointments', 400);

    $this->artisan('activitylog:clean', ['log' => 'medical-records', '--force' => true])
        ->expectsOutputToContain('Deleted 0 record(s) from the activity log.')->assertSuccessful();
    $this->artisan('activitylog:clean', ['--days' => 30, '--force' => true])->assertSuccessful();
    expect(DB::table('activity_log')->where('id', $medicalRecords)->exists())->toBeTrue()
        ->and(DB::table('activity_log')->where('id', $medicalFiles)->exists())->toBeTrue()
        ->and(DB::table('activity_log')->whereIn('id', [$auth, $appointments])->exists())->toBeFalse();
});

it('D-220 (4): argumen log hanya membersihkan log itu', function () {
    $auth = agedActivityLogRow('auth', 400);
    $appointments = agedActivityLogRow('appointments', 400);

    $this->artisan('activitylog:clean', ['log' => 'auth', '--force' => true])
        ->expectsOutputToContain('Deleted 1 record(s) from the activity log.')->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $auth]);
    $this->assertDatabaseHas('activity_log', ['id' => $appointments]);
});

it('D-220 (4): keluaran command bawaan menyebut jumlah yang dihapus, termasuk nol', function () {
    agedActivityLogRow('auth', 400);
    agedActivityLogRow('medical-records', 400);
    agedActivityLogRow('auth', 5);

    $this->artisan('activitylog:clean', ['--force' => true])
        ->expectsOutputToContain('Deleted 1 record(s) from the activity log.')->assertSuccessful();
    $this->artisan('activitylog:clean', ['--force' => true])
        ->expectsOutputToContain('Deleted 0 record(s) from the activity log.')->assertSuccessful();
    $this->assertDatabaseCount('activity_log', 2);
});

it('D-220 (4): konfigurasi memakai Action proyek tanpa merusak pencatatan audit paket', function () {
    expect(config('activitylog.clean_after_days'))->toBe(365)
        ->and(config('activitylog.actions.clean_log'))->toBe(CleanAuditLogs::class)
        ->and(config('activitylog.actions.log_activity'))->toBe(LogActivityWithBranches::class) // MT-T10.4-04, D-244 (5)
        ->and(is_subclass_of(LogActivityWithBranches::class, LogActivityAction::class))->toBeTrue()
        ->and(config('activitylog.enabled'))->toBeTrue()
        ->and(config('activitylog.default_log_name'))->toBe('default');

    activity('auth')->withProperties(['result' => 'success'])->log('login');

    $this->assertDatabaseHas('activity_log', ['log_name' => 'auth', 'description' => 'login']);
});

it('D-220 (4): jadwal harian 03:00 zona klinik, tanpa mutex tambahan', function () {
    $events = collect(Schedule::events())->filter(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', 'activitylog:clean'));
    expect($events)->toHaveCount(1);
    $event = $events->sole();

    expect($event->command)->toContain('--force')
        ->and($event->expression)->toBe('0 3 * * *')
        ->and($event->timezone)->toBe(config('clinic.timezone'))
        ->and($event->withoutOverlapping)->toBeFalse()->and($event->onOneServer)->toBeFalse();

    // 03:00 WIB = 20:00 UTC.
    $this->travelTo(CarbonImmutable::parse('2036-11-11 03:00:00', config('clinic.timezone')));
    expect($event->isDue(app()))->toBeTrue();
    foreach (['02:59:00', '03:01:00'] as $time) {
        $this->travelTo(CarbonImmutable::parse("2036-11-11 {$time}", config('clinic.timezone')));
        expect($event->isDue(app()))->toBeFalse();
    }
});

// ---------------------------------------------------------------- masa simpan per kelompok (PK-16a, D-451, D-602)

/** Peta masa simpan `audit_retention` (D-602): tahun 1|2|3|5|10, null = Selamanya; kelompok tak ada = 1 tahun. */
function setAuditRetention(array $map): void
{
    DB::table('system_settings')->updateOrInsert(['key' => 'audit_retention'], [
        'value' => json_encode($map), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('D-602, spec 10 §4.4: tiap kelompok yang dapat diatur memakai masa simpannya sendiri; batas tepat tahun×365 hari tetap disimpan', function () {
    setAuditRetention(['auth' => 3, 'access' => 2, 'schedules' => 10, 'appointments' => 5]);
    $kept = [
        'auth tepat 3 tahun' => agedActivityLogRow('auth', 3 * 365),
        'auth 400 hari' => agedActivityLogRow('auth', 400),
        'access tepat 2 tahun' => agedActivityLogRow('access', 2 * 365),
        'schedules 9 tahun' => agedActivityLogRow('schedules', 9 * 365),
        'appointments 4 tahun' => agedActivityLogRow('appointments', 4 * 365),
        'patients 365 hari (bawaan)' => agedActivityLogRow('patients', 365),
    ];
    $deleted = [
        'auth lewat 3 tahun' => agedActivityLogRow('auth', 3 * 365, 1),
        'access lewat 2 tahun' => agedActivityLogRow('access', 2 * 365, 1),
        'schedules lewat 10 tahun' => agedActivityLogRow('schedules', 10 * 365, 1),
        'appointments lewat 5 tahun' => agedActivityLogRow('appointments', 5 * 365, 1),
        'patients lewat 365 hari (bawaan, tak ada di peta)' => agedActivityLogRow('patients', 365, 1),
        'reports 2 tahun (bawaan)' => agedActivityLogRow('reports', 2 * 365),
    ];

    $this->artisan('activitylog:clean', ['--force' => true])->expectsOutputToContain('Deleted 6 record(s) from the activity log.')->assertSuccessful();

    foreach ($kept as $label => $id) {
        expect(DB::table('activity_log')->where('id', $id)->exists())->toBeTrue($label);
    }
    foreach ($deleted as $label => $id) {
        expect(DB::table('activity_log')->where('id', $id)->exists())->toBeFalse($label);
    }
});

it('D-602: Selamanya (null) tidak pernah dihapus; kelompok yang tidak ada di peta memakai bawaan 365 hari', function () {
    setAuditRetention(['auth' => null]);
    $forever = agedActivityLogRow('auth', 20000);
    $default = agedActivityLogRow('access', 366);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseHas('activity_log', ['id' => $forever]);
    $this->assertDatabaseMissing('activity_log', ['id' => $default]);
});

it('D-451, D-602: empat kelompok terkunci tidak pernah dihapus, walau peta (diubah langsung di database) memuat angka untuk mereka', function (string $logName) {
    setAuditRetention([$logName => 1]);
    $id = agedActivityLogRow($logName, 20000);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();
    $this->artisan('activitylog:clean', ['log' => $logName, '--days' => 1, '--force' => true])->assertSuccessful();

    $this->assertDatabaseHas('activity_log', ['id' => $id]);
})->with(['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings']);

it('D-602 (T2): --days hanya berlaku untuk log_name kosong atau tak dikenal; kelompok yang dapat diatur tetap memakai pengaturannya', function () {
    setAuditRetention(['access' => 3]);
    $auth100 = agedActivityLogRow('auth', 100);
    $access400 = agedActivityLogRow('access', 400);
    $unknown100 = agedActivityLogRow('log-masa-depan', 100);
    $default100 = agedActivityLogRow('default', 100);
    $null100 = agedActivityLogRow(null, 100);
    $unknown20 = agedActivityLogRow('log-masa-depan', 20);
    $null20 = agedActivityLogRow(null, 20);

    $this->artisan('activitylog:clean', ['--days' => 30, '--force' => true])->expectsOutputToContain('Deleted 3 record(s) from the activity log.')->assertSuccessful();

    expect(DB::table('activity_log')->whereIn('id', [$auth100, $access400, $unknown20, $null20])->count())->toBe(4)
        ->and(DB::table('activity_log')->whereIn('id', [$unknown100, $default100, $null100])->count())->toBe(0);
});

it('D-602 (T2): tanpa --days, log_name kosong atau tak dikenal tetap 365 hari', function () {
    $unknown = agedActivityLogRow('log-masa-depan', 366);
    $unknownKept = agedActivityLogRow('log-masa-depan', 365);
    $null = agedActivityLogRow(null, 366);

    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $unknown]);
    $this->assertDatabaseMissing('activity_log', ['id' => $null]);
    $this->assertDatabaseHas('activity_log', ['id' => $unknownKept]);
});

it('D-602 (T2): argumen log membersihkan satu kelompok memakai pengaturannya, dan log terkunci atau Selamanya menghapus nol', function () {
    setAuditRetention(['auth' => 2, 'access' => null]);
    $auth = agedActivityLogRow('auth', 2 * 365, 1);
    $authKept = agedActivityLogRow('auth', 400);
    $accessForever = agedActivityLogRow('access', 5000);
    $schedules = agedActivityLogRow('schedules', 400);
    $locked = agedActivityLogRow('system-settings', 5000);

    $this->artisan('activitylog:clean', ['log' => 'auth', '--force' => true])->expectsOutputToContain('Deleted 1 record(s) from the activity log.')->assertSuccessful();
    $this->artisan('activitylog:clean', ['log' => 'access', '--force' => true])->expectsOutputToContain('Deleted 0 record(s) from the activity log.')->assertSuccessful();
    $this->artisan('activitylog:clean', ['log' => 'system-settings', '--force' => true])->expectsOutputToContain('Deleted 0 record(s) from the activity log.')->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $auth]);
    expect(DB::table('activity_log')->whereIn('id', [$authKept, $accessForever, $schedules, $locked])->count())->toBe(4);
});

it('D-602: --days dengan argumen log kelompok yang dapat diatur tidak mengalahkan pengaturannya', function () {
    setAuditRetention(['auth' => 3]);
    $auth = agedActivityLogRow('auth', 400);

    $this->artisan('activitylog:clean', ['log' => 'auth', '--days' => 30, '--force' => true])->expectsOutputToContain('Deleted 0 record(s) from the activity log.')->assertSuccessful();

    $this->assertDatabaseHas('activity_log', ['id' => $auth]);
});

// ---------------------------------------------------------------- catatan pengiriman WhatsApp bukan catatan aktivitas (PK-44.13, D-825, D-827)

it('D-825, D-827, PK-44.13, kasus 7: activitylog:clean --force tidak menyentuh whatsapp_delivery_attempts, walau catatan pengiriman 20 × 365 hari (penjaga; domains/10-reports-audit/backend.md §3.4)', function () {
    $createdAt = now()->subDays(20 * 365);
    DB::table('whatsapp_delivery_attempts')->insert([
        'otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'main', 'destination_masked' => '0812••••7890',
        'request_id' => '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40', 'attempt_number' => 1, 'delivery_state' => 'accepted_by_client',
        'created_at' => $createdAt, 'updated_at' => $createdAt,
    ]);
    $audit = agedActivityLogRow('whatsapp', 400);

    $this->artisan('activitylog:clean', ['--force' => true])->expectsOutputToContain('Deleted 1 record(s) from the activity log.')->assertSuccessful();

    $this->assertDatabaseMissing('activity_log', ['id' => $audit]);
    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
});
