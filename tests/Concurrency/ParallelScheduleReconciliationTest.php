<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-26, domains/03-schedule-sessions/data.md §3: perubahan jadwal dan jam buka berurutan dengan pendaftaran petugas, sesi manual, batal
 * pendaftaran, dan Panggil. Urutan antarproses dibuat tetap dengan berkas penanda di dalam transaksi, bukan dengan waktu mulai proses.
 *
 * Sekarang Senin 21 Desember 2026 pukul 07.30 WIB. Cabang Padang buka setiap hari 07.00-21.00; drg. Sari praktik Senin 08.00-11.00.
 */
const SESSION_LOCKED = '/^select \* from `appointment_sessions` .*for update$/';
const CANDIDATES_READ = '/as `has_patients` from `appointment_sessions`/';
const CANDIDATES_LOCKED = '/`appointment_sessions`.*for update nowait$/';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 1]);
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji']);
    $this->sari = $this->owner->doctor()->sole();
    $this->sari->update(['late_after_minutes' => 15]);
    $this->padang = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id]);
    $this->schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ]);
    $this->session = fn (string $startsAt, string $endsAt, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ], $changes));
    $this->book = fn (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->create(['name' => 'Budi Uji']))->create(['appointment_session_id' => $session->id, 'status' => $status]);
    $this->patternChange = fn (): array => ['schedule', $this->owner->id, ['id' => $this->schedule->id, 'day_of_week' => 2]];
    /** Semua hari buka 07.00-21.00 kecuali Senin, yang ditutup pukul `$mondayCloses` (null = tutup). */
    $this->hoursChange = fn (?string $mondayCloses): array => ['hours', $this->owner->id, [
        'branch_id' => $this->padang->id,
        'days' => ($mondayCloses === null ? [] : [1 => ['07:00', $mondayCloses]]) + array_fill_keys(range(2, 7), ['07:00', '21:00']),
    ]];
    $this->markers = [];
    $this->marker = function (): string {
        return $this->markers[] = sys_get_temp_dir().'/reconciliation-'.Str::uuid();
    };
    /**
     * @param  array<string, array{0: list<mixed>, 1: array<string, mixed>}>  $commands  nama → [[mode, id petugas, data], urutan]
     */
    $this->runParallel = function (array $commands): array {
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $name => [[$mode, $actorId, $data], $order]) {
                $pool->as($name)->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-schedule-reconciliation.php'), $mode, (string) $actorId,
                    json_encode((object) $data, JSON_THROW_ON_ERROR), json_encode((object) $order, JSON_THROW_ON_ERROR),
                ]);
            }
        })->start()->wait();

        $outputs = [];
        foreach (array_keys($commands) as $name) {
            expect($results[$name]->exitCode())->toBe(0, $name.': '.$results[$name]->errorOutput());
            $outputs[$name] = json_decode($results[$name]->output(), true, flags: JSON_THROW_ON_ERROR);
            expect($outputs[$name]['database'])->toBe('toothfairy_poli_gigi_testing');
            if (isset($commands[$name][1]['after'])) {
                expect($outputs[$name]['signalled'])->toBeTrue("{$name} tidak pernah mencapai titik tunggu");
            }
        }

        return $outputs;
    };
});

afterEach(function () {
    foreach ($this->markers as $marker) {
        if (file_exists($marker)) {
            unlink($marker);
        }
    }
});

// ------------------------------------------------------------------ (a) pendaftaran petugas lawan perubahan pola

it('PK-26 (a): petugas sedang mendaftarkan pasien; perubahan pola mengulang, melihat pasien itu, dan menandai sesi', function () {
    $session = ($this->session)('2026-12-28 01:00:00', '2026-12-28 02:00:00', ['practice_schedule_id' => $this->schedule->id]);
    $patient = Patient::factory()->create();
    $locked = ($this->marker)();

    $outputs = ($this->runParallel)([
        'book' => [['book', $this->owner->id, ['patient_id' => $patient->id, 'session_id' => $session->id]], ['after' => SESSION_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'schedule' => [($this->patternChange)(), ['wait_for' => $locked]],
    ]);

    expect($outputs['book']['accepted'])->toBeTrue()->and($outputs['schedule']['accepted'])->toBeTrue()
        ->and($session->refresh()->state)->toBe(SessionState::Open)
        ->and($session->getRawOriginal('attention_reason'))->toBe('pattern_changed')
        ->and($session->appointments()->sole()->status)->toBe(AppointmentStatus::Registered);
});

it('PK-26 (a): pendaftaran yang selesai di antara pembacaan dan penguncian sesi terlihat lewat queue_version; sesi ditandai, bukan dibatalkan', function () {
    $session = ($this->session)('2026-12-28 01:00:00', '2026-12-28 02:00:00', ['practice_schedule_id' => $this->schedule->id]);
    $patient = Patient::factory()->create();
    [$read, $booked] = [($this->marker)(), ($this->marker)()];

    $outputs = ($this->runParallel)([
        'schedule' => [($this->patternChange)(), ['after' => CANDIDATES_READ, 'signal' => $read, 'hold_until' => $booked]],
        'book' => [['book', $this->owner->id, ['patient_id' => $patient->id, 'session_id' => $session->id]], ['wait_for' => $read, 'done' => $booked]],
    ]);

    expect($outputs['book']['accepted'])->toBeTrue()->and($outputs['schedule']['accepted'])->toBeTrue()
        ->and($session->refresh()->state)->toBe(SessionState::Open)
        ->and($session->getRawOriginal('attention_reason'))->toBe('pattern_changed')
        ->and(Activity::query()->where('description', 'auto_cancel_session')->count())->toBe(0);
});

it('PK-26 (a): perubahan pola memegang sesi lebih dulu; pendaftaran petugas ditolak dan sesi Dibatalkan tetap kosong', function () {
    $session = ($this->session)('2026-12-28 01:00:00', '2026-12-28 02:00:00', ['practice_schedule_id' => $this->schedule->id]);
    $patient = Patient::factory()->create();
    $locked = ($this->marker)();

    $outputs = ($this->runParallel)([
        'schedule' => [($this->patternChange)(), ['after' => CANDIDATES_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'book' => [['book', $this->owner->id, ['patient_id' => $patient->id, 'session_id' => $session->id]], ['wait_for' => $locked]],
    ]);

    expect($outputs['schedule']['accepted'])->toBeTrue()->and($outputs['book']['accepted'])->toBeFalse()
        ->and($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($session->appointments()->count())->toBe(0);
});

// ------------------------------------------------------------------ (b) sesi manual lawan jam buka

it('PK-26 (b): sesi manual memegang kunci lebih dulu; jam buka yang menyempit menunggu lalu membatalkan sesi itu', function (bool $doctorHasOtherSession) {
    // Tanpa sesi lain, dokter itu tidak ada di daftar dokter yang dibaca sebelum transaksi: percobaan pertama wajib diulang.
    if ($doctorHasOtherSession) {
        ($this->session)('2026-12-29 01:00:00', '2026-12-29 02:00:00');
    }
    $locked = ($this->marker)();

    $outputs = ($this->runParallel)([
        'session' => [['session', $this->owner->id, [
            'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28', 'start_time' => '15:00', 'end_time' => '16:00', 'capacity' => 5,
        ]], ['after' => '/from `branches` .*(for share|lock in share mode)$/', 'signal' => $locked, 'hold_ms' => 300]],
        'hours' => [($this->hoursChange)('12:00'), ['wait_for' => $locked]],
    ]);

    expect($outputs['session']['accepted'])->toBeTrue()->and($outputs['hours']['accepted'])->toBeTrue()
        ->and(AppointmentSession::query()->where('starts_at', '2026-12-28 08:00:00')->sole()->state)->toBe(SessionState::Cancelled);
})->with(['dokter sudah punya sesi lain' => true, 'dokter belum punya sesi' => false]);

it('PK-26 (b): jam buka menyempit lebih dulu; sesi manual yang menunggu ditolak', function () {
    ($this->session)('2026-12-29 01:00:00', '2026-12-29 02:00:00');
    $locked = ($this->marker)();

    $outputs = ($this->runParallel)([
        'hours' => [($this->hoursChange)('12:00'), ['after' => '/from `branches` .*for update$/', 'signal' => $locked, 'hold_ms' => 300]],
        'session' => [['session', $this->owner->id, [
            'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28', 'start_time' => '15:00', 'end_time' => '16:00', 'capacity' => 5,
        ]], ['wait_for' => $locked]],
    ]);

    expect($outputs['hours']['accepted'])->toBeTrue()->and($outputs['session']['accepted'])->toBeFalse()
        ->and(AppointmentSession::query()->count())->toBe(1);
});

// ------------------------------------------------------------------ (c) dan (d) tanpa deadlock

it('PK-26 (c): ubah pola lawan batal pendaftaran di sesi jadwal itu selesai tanpa deadlock', function (bool $cancelFirst) {
    $session = ($this->session)('2026-12-28 01:00:00', '2026-12-28 02:00:00', ['practice_schedule_id' => $this->schedule->id]);
    $appointment = ($this->book)($session);
    $locked = ($this->marker)();
    $cancel = ['cancel', $this->owner->id, ['appointment_id' => $appointment->id]];

    $outputs = ($this->runParallel)($cancelFirst ? [
        'cancel' => [$cancel, ['after' => SESSION_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'schedule' => [($this->patternChange)(), ['wait_for' => $locked]],
    ] : [
        'schedule' => [($this->patternChange)(), ['after' => CANDIDATES_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'cancel' => [$cancel, ['wait_for' => $locked]],
    ]);

    expect($outputs['cancel']['accepted'])->toBeTrue()->and($outputs['schedule']['accepted'])->toBeTrue()
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($session->refresh()->state)->toBe($cancelFirst ? SessionState::Cancelled : SessionState::Open)
        ->and($session->getRawOriginal('attention_reason'))->toBe($cancelFirst ? null : 'pattern_changed');
})->with(['batal dulu' => true, 'ubah pola dulu' => false]);

it('PK-26 (d): Panggil pasien lawan jam buka yang menutup hari itu selesai tanpa deadlock; sesi berpasien ditandai', function (bool $callFirst) {
    $session = ($this->session)('2026-12-21 01:00:00', '2026-12-21 02:00:00');
    $appointment = ($this->book)($session, AppointmentStatus::Waiting);
    $locked = ($this->marker)();
    $call = ['call', $this->owner->id, ['appointment_id' => $appointment->id]];

    $outputs = ($this->runParallel)($callFirst ? [
        'call' => [$call, ['after' => SESSION_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'hours' => [($this->hoursChange)(null), ['wait_for' => $locked]],
    ] : [
        'hours' => [($this->hoursChange)(null), ['after' => CANDIDATES_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'call' => [$call, ['wait_for' => $locked]],
    ]);

    expect($outputs['call']['accepted'])->toBeTrue()->and($outputs['hours']['accepted'])->toBeTrue()
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($session->refresh()->state)->toBe(SessionState::Open)
        ->and($session->getRawOriginal('attention_reason'))->toBe('outside_opening_hours');
})->with(['Panggil dulu' => true, 'jam buka dulu' => false]);

it('PK-26, D-670 (e): jam buka dilebarkan (pengosong penanda) bersamaan dengan geser sesi bertanda yang sama selesai tanpa deadlock dan berakhir konsisten', function (bool $shiftFirst) {
    // Senin diperpendek ke 16.00 sehingga sesi 17.00 berpasien bertanda; jam buka dilebarkan ke 21.00 sementara petugas menggesernya ke 15.00.
    $this->padang->openingHours()->where('day_of_week', 1)->update(['closes_at' => '16:00']);
    $session = ($this->session)('2026-12-28 10:00:00', '2026-12-28 11:00:00', ['practice_schedule_id' => $this->schedule->id, 'attention_reason' => 'outside_opening_hours']);
    $session->forceFill(['issued_starts_at' => '2026-12-28 01:00:00', 'issued_ends_at' => '2026-12-28 02:00:00'])->save();
    ($this->book)($session);
    $locked = ($this->marker)();
    $shift = ['shift', $this->owner->id, ['id' => $session->id, 'date' => '2026-12-28', 'start_time' => '15:00', 'end_time' => '16:00']];

    $outputs = ($this->runParallel)($shiftFirst ? [
        'shift' => [$shift, ['after' => SESSION_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'hours' => [($this->hoursChange)('21:00'), ['wait_for' => $locked]],
    ] : [
        'hours' => [($this->hoursChange)('21:00'), ['after' => CANDIDATES_LOCKED, 'signal' => $locked, 'hold_ms' => 300]],
        'shift' => [$shift, ['wait_for' => $locked]],
    ]);

    // Urutan mana pun: tidak ada deadlock atau galat server (kode keluar 0 diperiksa runParallel), geser diterima, penanda kosong,
    // sesi tetap Dibuka pada 15.00, dan jam buka Senin menjadi 21.00. Hanya geser yang menaikkan queue_version.
    expect($outputs['shift']['accepted'])->toBeTrue()->and($outputs['hours']['accepted'])->toBeTrue()
        ->and($session->refresh()->state)->toBe(SessionState::Open)
        ->and($session->getRawOriginal('attention_reason'))->toBeNull()
        ->and($session->starts_at->toISOString())->toBe('2026-12-28T08:00:00.000000Z')
        ->and($session->queue_version)->toBe(1)
        ->and($this->padang->openingHours()->where('day_of_week', 1)->sole()->closes_at)->toStartWith('21:00')
        ->and(Activity::query()->where('description', 'auto_cancel_session')->count())->toBe(0);
})->with(['geser dulu' => true, 'jam buka dulu' => false]);

// ------------------------------------------------------------------ percobaan habis

it('PK-26: sesi yang terus dipakai petugas lain menghabiskan percobaan; pesan tampil di isian layar itu dan tidak ada data yang berubah', function (string $path, string $errorKey) {
    Sleep::fake();
    $session = ($this->session)('2026-12-28 01:00:00', '2026-12-28 02:00:00', ['practice_schedule_id' => $this->schedule->id]);
    $exception = BranchOpeningException::factory()->open('06:00', '22:00')->create(['branch_id' => $this->padang->id, 'date' => '2027-01-04']);
    $extraHours = ($this->session)('2027-01-04 14:00:00', '2027-01-04 15:00:00');
    $admin = User::factory()->withCurrentConsent()->adminOf($this->padang)->create();
    $assistant = User::factory()->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'assistant_user_id' => $assistant->id]);
    $state = fn (): array => [
        AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all(), $this->schedule->refresh()->getRawOriginal(),
        $this->padang->openingHours()->orderBy('id')->get()->map->getRawOriginal()->all(), $this->padang->openingExceptions()->get()->map->getRawOriginal()->all(),
        $assignment->refresh()->getRawOriginal(), DB::table('schedule_exceptions')->count(), Activity::query()->count(),
    ];
    $before = $state();
    $closed = ['date' => '2026-12-28', 'is_closed' => true, 'opens_at' => null, 'closes_at' => null, 'reason' => null];
    $opening = "/admin/branches/{$this->padang->id}";

    config(['database.connections.mysql_holder' => config('database.connections.mysql')]);
    $holder = DB::connection('mysql_holder');
    $holder->beginTransaction();
    try {
        $holder->table('appointment_sessions')->whereIn('id', [$session->id, $extraHours->id])->orderBy('id')->lockForUpdate()->get();
        $response = match ($path) {
            'jadwal' => $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $this->schedule), ['day_of_week' => 2]),
            'pengecualian dokter' => $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), ['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28']),
            'onboarding' => $this->actingAs($assistant)->postJson(route('staff.onboarding.complete', $assignment), [
                'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
                'practice_schedules' => [['id' => $this->schedule->id, 'day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '11:00', 'session_duration_minutes' => 60, 'default_capacity' => 5]],
            ]),
            'jam mingguan' => $this->actingAs($admin)->putJson("{$opening}/opening-hours", ['days' => array_map(fn (int $day): array => [
                'day_of_week' => $day, 'is_open' => $day !== 1, 'opens_at' => $day === 1 ? null : '07:00', 'closes_at' => $day === 1 ? null : '21:00',
            ], range(1, 7))]),
            'tambah pengecualian' => $this->actingAs($admin)->postJson("{$opening}/opening-exceptions", $closed),
            'ubah pengecualian' => $this->actingAs($admin)->patchJson("{$opening}/opening-exceptions/{$exception->id}", $closed),
            'hapus pengecualian' => $this->actingAs($admin)->deleteJson("{$opening}/opening-exceptions/{$exception->id}"),
        };
    } finally {
        $holder->rollBack();
        DB::purge('mysql_holder');
    }

    $response->assertUnprocessable()->assertJsonPath('errors', [$errorKey => ['Jadwal sedang dipakai petugas lain. Silakan simpan lagi.']]);
    expect($state())->toBe($before);
    Sleep::assertSleptTimes(4);
})->with([
    ['jadwal', 'start_time'], ['pengecualian dokter', 'date'], ['onboarding', 'assignment'], ['jam mingguan', 'days'],
    ['tambah pengecualian', 'date'], ['ubah pengecualian', 'date'], ['hapus pengecualian', 'date'],
]);
