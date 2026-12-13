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
// yang tersisa = sebelas kelompok yang dapat diatur (bawaan 365 hari) + `default` (log_name tak dikenal, tetap 365 hari).
const CLEANABLE_LOG_NAMES = [
    'auth', 'access', 'schedules', 'appointments', 'patients', 'consents', 'reports',
    'tooth-conditions', 'doctor-settings', 'whatsapp', 'branches', 'default',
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
