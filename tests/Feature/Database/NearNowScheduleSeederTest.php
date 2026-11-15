<?php

use App\Actions\Appointments\EnsureAppointmentSessionAvailable;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NearNowScheduleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

// D-233 (keputusan user 15 Nov 2026): alat uji visual, bukan fitur aplikasi. Senin 2026-11-16 07:10 UTC = 14:10 WIB.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-16 07:10:00', 'UTC'));
});

function nearNowRun(): void
{
    test()->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])->assertSuccessful();
}

function nearNowPair(Doctor $doctor, Branch $branch, bool $active = true): DoctorBranch
{
    return DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => $active]);
}

function nearNowDoctorWithPair(?Branch $branch = null): Doctor
{
    $doctor = Doctor::factory()->create();
    nearNowPair($doctor, $branch ?? Branch::factory()->create());

    return $doctor;
}

/** @return list<string> */
function nearNowStarts(Doctor $doctor): array
{
    return AppointmentSession::query()->where('doctor_id', $doctor->id)->orderBy('starts_at')
        ->get()->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all();
}

it('D-233: setiap dokter aktif mendapat satu jadwal dan empat sesi 30 menit dengan jam lokal benar, sesi pertama sedang berjalan', function () {
    $branch = Branch::factory()->create();
    $doctors = [nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch)];

    nearNowRun();

    expect(PracticeSchedule::query()->count())->toBe(2)->and(AppointmentSession::query()->count())->toBe(8);
    foreach ($doctors as $doctor) {
        $schedule = PracticeSchedule::query()->where('doctor_id', $doctor->id)->sole();
        expect($schedule->branch_id)->toEqual($branch->id)
            ->and($schedule->day_of_week)->toEqual(1)
            ->and($schedule->start_time)->toBe('14:00:00')
            ->and($schedule->end_time)->toBe('16:00:00')
            ->and($schedule->session_duration_minutes)->toEqual(30)
            ->and($schedule->default_capacity)->toEqual(5)
            ->and($schedule->is_active)->toBeTrue();

        $sessions = AppointmentSession::query()->where('doctor_id', $doctor->id)->orderBy('starts_at')->get();
        expect($sessions->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all())
            ->toBe(['2026-11-16 07:00:00', '2026-11-16 07:30:00', '2026-11-16 08:00:00', '2026-11-16 08:30:00'])
            ->and($sessions->map(fn (AppointmentSession $session): string => $session->ends_at->toDateTimeString())->all())
            ->toBe(['2026-11-16 07:30:00', '2026-11-16 08:00:00', '2026-11-16 08:30:00', '2026-11-16 09:00:00'])
            ->and($sessions->map(fn (AppointmentSession $session): bool => ClinicClock::isSessionRunning($session->starts_at, $session->ends_at))->all())
            ->toBe([true, false, false, false]);
        foreach ($sessions as $session) {
            expect($session->state)->toBe(SessionState::Open)
                ->and($session->capacity)->toEqual(5)
                ->and($session->practice_schedule_id)->toEqual($schedule->id)
                ->and($session->branch_id)->toEqual($branch->id)
                ->and($session->queue_version)->toEqual(0)
                ->and($session->current_appointment_id)->toBeNull();
        }
    }
});

it('D-232, D-233: sesi hasil seeder dapat didaftari, baik yang berjalan maupun yang akan datang', function () {
    $doctor = nearNowDoctorWithPair();
    $patient = Patient::factory()->create();

    nearNowRun();

    foreach (AppointmentSession::query()->where('doctor_id', $doctor->id)->orderBy('starts_at')->get() as $session) {
        expect($session->hasActivePractice())->toBeTrue()
            ->and(fn () => app(EnsureAppointmentSessionAvailable::class)->handle($patient, $session))->not->toThrow(ValidationException::class);
    }
});

it('D-233: jam dan hari memakai zona waktu cabang', function (string $timezone, string $utcNow, string $start, string $end, int $day, string $firstUtc) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $doctor = nearNowDoctorWithPair(Branch::factory()->create(['timezone' => $timezone]));

    nearNowRun();

    $schedule = PracticeSchedule::query()->where('doctor_id', $doctor->id)->sole();
    expect($schedule->start_time)->toBe($start)
        ->and($schedule->end_time)->toBe($end)
        ->and($schedule->day_of_week)->toEqual($day)
        ->and(nearNowStarts($doctor)[0])->toBe($firstUtc)
        ->and(AppointmentSession::query()->count())->toBe(4);
})->with([
    'WITA 15:10' => ['Asia/Makassar', '2026-11-16 07:10:00', '15:00:00', '17:00:00', 1, '2026-11-16 07:00:00'],
    'WIT 16:10' => ['Asia/Jayapura', '2026-11-16 07:10:00', '16:00:00', '18:00:00', 1, '2026-11-16 07:00:00'],
    'Minggu 17:10 UTC = Senin 00:10 WIB' => ['Asia/Jakarta', '2026-11-15 17:10:00', '00:00:00', '02:00:00', 1, '2026-11-15 17:00:00'],
]);

it('D-233: dokter tanpa pasangan dihubungkan ke cabang pilot aktif lalu dibuatkan jadwal dan sesi', function () {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $pilot = Branch::factory()->create(['name' => 'Cabang Pilot Uji']);
    Branch::factory()->create(['name' => 'Cabang Lain']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('drg. Uji Satu: dihubungkan ke cabang pilot Cabang Pilot Uji.')
        ->expectsOutputToContain('drg. Uji Satu — Cabang Pilot Uji: 4 sesi baru (14:00–16:00 WIB).')
        ->assertSuccessful();

    $pair = DoctorBranch::query()->where('doctor_id', $doctor->id)->sole();
    expect($pair->branch_id)->toEqual($pilot->id)->and($pair->is_active)->toBeTrue()
        ->and(PracticeSchedule::query()->where('doctor_id', $doctor->id)->sole()->branch_id)->toEqual($pilot->id)
        ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(4)
        ->and(AppointmentSession::query()->first()?->hasActivePractice())->toBeTrue();
});

it('D-233: dokter dilewati dan dilaporkan, tanpa data baru, bila praktiknya tidak bisa dipakai', function (string $scenario, string $message) {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $branch = Branch::factory()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu', 'is_active' => $scenario !== 'dokter nonaktif']);
    match ($scenario) {
        'pasangan nonaktif' => nearNowPair($doctor, $branch, false),
        'cabang nonaktif' => nearNowPair($doctor, Branch::factory()->create(['name' => 'Cabang Uji Satu', 'is_active' => false])),
        'pengecualian hari ini' => ScheduleException::factory()->create(['doctor_id' => nearNowPair($doctor, $branch)->doctor_id, 'branch_id' => $branch->id, 'date' => '2026-11-16']),
        'pilot nonaktif' => Branch::factory()->create(['name' => 'Cabang Pilot Uji', 'is_active' => false]),
        'pilot tidak ada' => null,
        default => nearNowPair($doctor, $branch),
    };
    $pairs = DoctorBranch::query()->orderBy('id')->get()->toArray();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain($message)
        ->expectsOutputToContain('Sesi dibuat: 0; dokter dilewati: 1.')
        ->assertSuccessful();

    expect(PracticeSchedule::query()->count())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(0)
        ->and(DoctorBranch::query()->orderBy('id')->get()->toArray())->toBe($pairs);
})->with([
    'dokter nonaktif' => ['dokter nonaktif', 'drg. Uji Satu dilewati: dokter nonaktif.'],
    'pasangan nonaktif' => ['pasangan nonaktif', 'drg. Uji Satu dilewati: cabang praktiknya sudah dilepas atau cabangnya nonaktif.'],
    'cabang nonaktif' => ['cabang nonaktif', 'drg. Uji Satu dilewati: cabang praktiknya sudah dilepas atau cabangnya nonaktif.'],
    'pengecualian hari ini' => ['pengecualian hari ini', 'drg. Uji Satu dilewati: ada pengecualian jadwal hari ini di Cabang Uji Satu.'],
    'tanpa pasangan, cabang pilot nonaktif' => ['pilot nonaktif', 'drg. Uji Satu dilewati: belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'],
    'tanpa pasangan, cabang pilot tidak ada' => ['pilot tidak ada', 'drg. Uji Satu dilewati: belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'],
]);

it('D-233: dokter tanpa pasangan yang dilewati tidak dibuatkan pasangan baru', function (string $reason) {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $pilot = Branch::factory()->create(['name' => 'Cabang Pilot Uji']);
    $doctor = Doctor::factory()->create();
    if ($reason === 'pengecualian') {
        ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $pilot->id, 'date' => '2026-11-16']);
    } else {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 16:40:00', 'UTC'));
    }

    nearNowRun();

    expect(DoctorBranch::query()->count())->toBe(0)->and(PracticeSchedule::query()->count())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(0);
})->with(['pengecualian', 'tengah malam']);

it('D-233: pengecualian tanggal, cabang, atau dokter lain tidak menghalangi', function () {
    $branch = Branch::factory()->create();
    $doctor = nearNowDoctorWithPair($branch);
    $other = nearNowDoctorWithPair($branch);
    $otherBranch = Branch::factory()->create();
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2026-11-17']);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $otherBranch->id, 'date' => '2026-11-16']);
    ScheduleException::factory()->create(['doctor_id' => $other->id, 'branch_id' => $branch->id, 'date' => '2026-11-16']);

    nearNowRun();

    expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(4)
        ->and(AppointmentSession::query()->where('doctor_id', $other->id)->count())->toBe(0);
});

it('D-233, D-229: memakai pasangan aktif pertama yang cabangnya aktif dan hanya satu cabang per dokter', function () {
    [$a, $b, $c, $d] = Branch::factory()->count(4)->create();
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    $first = Doctor::factory()->create();
    nearNowPair($first, $a, false);
    nearNowPair($first, $b);
    $second = Doctor::factory()->create();
    nearNowPair($second, $inactiveBranch);
    nearNowPair($second, $c);
    $third = Doctor::factory()->create();
    nearNowPair($third, $d);
    nearNowPair($third, $a);

    nearNowRun();

    foreach ([[$first, $b], [$second, $c], [$third, $d]] as [$doctor, $branch]) {
        expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->pluck('branch_id')->unique()->values()->all())->toEqual([$branch->id])
            ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(4);
    }
    expect(DoctorBranch::query()->where('doctor_id', $first->id)->where('branch_id', $a->id)->sole()->is_active)->toBeFalse();
});

it('D-233: dijalankan dua kali di jam yang sama tidak menambah jadwal atau sesi', function () {
    nearNowDoctorWithPair();
    nearNowRun();
    $schedules = PracticeSchedule::query()->orderBy('id')->get()->toArray();
    $sessions = AppointmentSession::query()->orderBy('id')->get()->toArray();

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('dilewati: semua slot sudah terisi sesi lain.')
        ->assertSuccessful();

    expect(PracticeSchedule::query()->orderBy('id')->get()->toArray())->toBe($schedules)
        ->and(AppointmentSession::query()->orderBy('id')->get()->toArray())->toBe($sessions);
});

it('D-100, D-233: slot yang bentrok dengan sesi dokter yang sudah ada saja yang dilewati', function (array $existing, array $expectedNewStarts, bool $hasSchedule, string $message) {
    $other = Branch::factory()->create();
    $doctor = nearNowDoctorWithPair();
    foreach ($existing as [$start, $end, $state]) {
        AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $other->id, 'starts_at' => $start, 'ends_at' => $end, 'state' => $state,
        ]);
    }

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain($message)
        ->assertSuccessful();

    $newStarts = array_values(array_diff(nearNowStarts($doctor), array_map(fn (array $row): string => $row[0], $existing)));
    expect($newStarts)->toBe($expectedNewStarts)
        ->and(PracticeSchedule::query()->count())->toBe($hasSchedule ? 1 : 0);
    if ($hasSchedule) {
        expect(PracticeSchedule::query()->sole()->end_time)->toBe('16:00:00');
    }
})->with([
    'satu slot sudah ada (cabang lain)' => [
        [['2026-11-16 07:30:00', '2026-11-16 08:00:00', SessionState::Open]],
        ['2026-11-16 07:00:00', '2026-11-16 08:00:00', '2026-11-16 08:30:00'], true,
        '3 sesi baru (14:00–16:00 WIB). 1 slot dilewati karena sudah ada sesi.',
    ],
    'tumpang sebagian dan dibatalkan tetap bentrok' => [
        [['2026-11-16 07:45:00', '2026-11-16 08:15:00', SessionState::Cancelled]],
        ['2026-11-16 07:00:00', '2026-11-16 08:30:00'], true,
        '2 sesi baru (14:00–16:00 WIB). 2 slot dilewati karena sudah ada sesi.',
    ],
    'semua slot bentrok' => [
        [['2026-11-16 06:50:00', '2026-11-16 09:10:00', SessionState::Open]],
        [], false,
        'dilewati: semua slot sudah terisi sesi lain.',
    ],
]);

it('D-233: jadwal identik yang sudah ada dipakai ulang tanpa diubah dan jadwal lain tidak disentuh', function () {
    $branch = Branch::factory()->create();
    $doctor = nearNowDoctorWithPair($branch);
    $identical = PracticeSchedule::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '14:00:00',
        'end_time' => '16:00:00', 'session_duration_minutes' => 30, 'default_capacity' => 3, 'is_active' => false,
    ]);
    $unrelated = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 3]);
    $before = [$identical->fresh()?->toArray(), $unrelated->fresh()?->toArray()];

    nearNowRun();

    expect(PracticeSchedule::query()->count())->toBe(2)
        ->and([$identical->fresh()?->toArray(), $unrelated->fresh()?->toArray()])->toBe($before)
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->count())->toBe(4)
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->pluck('capacity')->unique()->values()->all())->toEqual([5]);
});

it('D-233: sesi yang berakhir lewat tengah malam lokal tidak dibuat', function (string $utcNow, array $expectedStarts, ?string $scheduleStart, ?string $scheduleEnd) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $doctor = nearNowDoctorWithPair();

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class]);
    if ($expectedStarts === []) {
        $command->expectsOutputToContain('dilewati: terlalu dekat tengah malam.');
    }
    // PendingCommand baru berjalan saat run()/dibuang; panggil run() agar data sudah ada sebelum dicek.
    expect($command->run())->toBe(0)
        ->and(nearNowStarts($doctor))->toBe($expectedStarts)
        ->and(PracticeSchedule::query()->get()->map(fn (PracticeSchedule $schedule): array => [$schedule->start_time, $schedule->end_time])->all())
        ->toBe($scheduleStart === null ? [] : [[$scheduleStart, $scheduleEnd]]);
})->with([
    '22:50 WIB' => ['2026-11-16 15:50:00', ['2026-11-16 15:30:00', '2026-11-16 16:00:00'], '22:30:00', '23:30:00'],
    '23:00 WIB tepat' => ['2026-11-16 16:00:00', ['2026-11-16 16:00:00'], '23:00:00', '23:30:00'],
    '23:29 WIB' => ['2026-11-16 16:29:00', ['2026-11-16 16:00:00'], '23:00:00', '23:30:00'],
    '23:40 WIB' => ['2026-11-16 16:40:00', [], null, null],
    '00:00 WIB hari baru' => ['2026-11-16 17:00:00', ['2026-11-16 17:00:00', '2026-11-16 17:30:00', '2026-11-16 18:00:00', '2026-11-16 18:30:00'], '00:00:00', '02:00:00'],
]);

it('D-206, D-233: di luar local/testing tidak ada query dan tidak ada data tertulis', function (string $environment) {
    app()['env'] = $environment;
    nearNowDoctorWithPair();
    DB::enableQueryLog();

    try {
        app(NearNowScheduleSeeder::class)->run();
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    expect($queries)->toBe([])->and(PracticeSchedule::query()->count())->toBe(0)->and(AppointmentSession::query()->count())->toBe(0);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class, '--force' => true])
        ->expectsOutputToContain('Seeder uji jadwal hanya berjalan di local/testing; tidak ada yang diubah.')
        ->assertSuccessful();
    expect(PracticeSchedule::query()->count())->toBe(0)->and(AppointmentSession::query()->count())->toBe(0);
})->with(['production', 'staging']);

it('D-233: tanpa audit, notifikasi, pasien, atau pendaftaran, dan data lama tidak berubah', function () {
    Notification::fake();
    $branch = Branch::factory()->create();
    $doctor = nearNowDoctorWithPair($branch);
    Doctor::factory()->create(['is_active' => false]);
    $existing = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => '2026-11-16 07:30:00', 'ends_at' => '2026-11-16 08:00:00']);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2026-11-20']);
    $snapshot = fn (): array => [
        User::query()->orderBy('id')->get()->toArray(), Doctor::query()->orderBy('id')->get()->toArray(),
        DoctorBranch::query()->orderBy('id')->get()->toArray(), Branch::query()->orderBy('id')->get()->toArray(),
        ScheduleException::query()->orderBy('id')->get()->toArray(), $existing->fresh()?->toArray(),
    ];
    $before = $snapshot();

    nearNowRun();

    expect($snapshot())->toBe($before)
        ->and(DB::table('activity_log')->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(Patient::query()->count())->toBe(0)
        ->and(Appointment::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('D-233: ringkasan konsol menghitung sesi dibuat dan dokter dilewati', function () {
    $branch = Branch::factory()->create(['name' => 'Cabang Uji Satu']);
    Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair(Doctor::query()->sole(), $branch);
    Doctor::factory()->create(['display_name' => 'drg. Uji Dua', 'is_active' => false]);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('drg. Uji Satu — Cabang Uji Satu: 4 sesi baru (14:00–16:00 WIB).')
        ->expectsOutputToContain('Sesi dibuat: 4; dokter dilewati: 1.')
        ->assertSuccessful();
});

it('D-233: DatabaseSeeder tidak memanggil seeder ini', function () {
    app()['env'] = 'local';

    $this->seed(DatabaseSeeder::class);

    expect(Doctor::query()->count())->toBeGreaterThan(0)
        ->and(PracticeSchedule::query()->count())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(0);
});
