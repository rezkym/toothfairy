<?php

use App\Actions\Appointments\EnsureAppointmentSessionAvailable;
use App\Actions\Schedules\GenerateSessions;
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
// D-393 (keputusan user 4 Des 2026): sesi 60 menit kapasitas 1, maksimal 5 sesi per dokter per hari, pola mingguan per dokter
// (domains/03-schedule-sessions/data.md §NearNowScheduleSeeder): hari ini 5 sesi dekat jam sekarang (14:00–19:00 WIB = 07:00–12:00 UTC), 17/11–22/11 mengikuti pola.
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
    nearNowPair($doctor, $branch ?? Branch::factory()->withOpeningHours()->create());

    return $doctor;
}

/**
 * Pola mingguan D-393 (domains/03-schedule-sessions/data.md §NearNowScheduleSeeder): profil = doctor_id % 3; per hari ISO daftar blok [jam mulai lokal, jumlah sesi].
 *
 * @return array{label: string, days: array<int, list<array{string, int}>>}
 */
function nearNowProfile(Doctor $doctor): array
{
    return [
        ['label' => 'pagi', 'days' => [1 => [['08:00', 3]], 2 => [['08:00', 5]], 3 => [['08:00', 2]], 4 => [['08:00', 4]], 5 => [['08:00', 1]], 6 => [], 7 => []]],
        ['label' => 'sore', 'days' => [1 => [['15:00', 2]], 2 => [], 3 => [['15:00', 4]], 4 => [['15:00', 3]], 5 => [['15:00', 5]], 6 => [['15:00', 1]], 7 => []]],
        ['label' => 'pagi dan sore', 'days' => [1 => [['09:00', 2], ['16:00', 2]], 2 => [['09:00', 1], ['16:00', 2]], 3 => [], 4 => [['09:00', 3], ['16:00', 1]], 5 => [['09:00', 2]], 6 => [['09:00', 1], ['16:00', 1]], 7 => []]],
    ][$doctor->id % 3];
}

function nearNowDayCount(Doctor $doctor, int $isoDay): int
{
    return array_sum(array_column(nearNowProfile($doctor)['days'][$isoDay], 1));
}

/** Tanggal minggu 17/11–22/11 (Selasa..Minggu) untuk hari ISO 2..7 saat hari ini Senin 16/11. */
function nearNowWeekDate(int $isoDay): CarbonImmutable
{
    return CarbonImmutable::parse('2026-11-16', 'Asia/Jakarta')->addDays($isoDay - 1);
}

/** @return array{count: int, blocks: int, holidays: list<int>} Pola minggu (hari ISO 2..7, tanpa hari ini). */
function nearNowWeek(Doctor $doctor): array
{
    $days = array_slice(nearNowProfile($doctor)['days'], 1, null, true);

    return [
        'count' => array_sum(array_map(fn (int $isoDay): int => nearNowDayCount($doctor, $isoDay), array_keys($days))),
        'blocks' => array_sum(array_map('count', $days)),
        'holidays' => array_keys(array_filter($days, fn (array $blocks): bool => $blocks === [])),
    ];
}

function nearNowWeekLine(Doctor $doctor, string $branchName, ?int $count = null, string $abbreviation = 'WIB'): string
{
    $week = nearNowWeek($doctor);
    $holidays = implode(', ', array_map(fn (int $isoDay): string => nearNowWeekDate($isoDay)->format('d/m'), $week['holidays']));

    return sprintf('%s — %s: %d sesi baru 17/11–22/11 (praktik %s %s; libur %s).', $doctor->display_name, $branchName,
        $count ?? $week['count'], nearNowProfile($doctor)['label'], $abbreviation, $holidays);
}

/** @return list<string> */
function nearNowStarts(Doctor $doctor): array
{
    return AppointmentSession::query()->where('doctor_id', $doctor->id)->orderBy('starts_at')
        ->get()->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all();
}

/** @return array{int, string} Hari ISO lokal hari ini dan batas akhir hari ini (awal hari berikutnya, UTC). */
function nearNowTodayBounds(string $timezone = 'Asia/Jakarta'): array
{
    $today = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $timezone)->startOfDay();

    return [$today->dayOfWeekIso, ClinicClock::toUtc($today->addDay())->toDateTimeString()];
}

/** @return list<string> Awal sesi dokter yang jatuh pada tanggal lokal hari ini saja (D-235: minggu dihitung terpisah). */
function nearNowTodayStarts(Doctor $doctor, string $timezone = 'Asia/Jakarta'): array
{
    return AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '<', nearNowTodayBounds($timezone)[1])->orderBy('starts_at')
        ->get()->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all();
}

/** Awal sesi pertama pola sesudah hari ini (UTC), dihitung dari tanggal lokal besok. */
function nearNowFirstWeekStartUtc(Doctor $doctor, string $timezone, CarbonImmutable $tomorrowLocal): string
{
    for ($date = $tomorrowLocal; ; $date = $date->addDay()) {
        $blocks = nearNowProfile($doctor)['days'][$date->dayOfWeekIso];
        if ($blocks !== []) {
            return CarbonImmutable::parse($date->toDateString().' '.$blocks[0][0], $timezone)->setTimezone('UTC')->toDateTimeString();
        }
    }
}

it('D-233, D-393: setiap dokter aktif mendapat jadwal dan lima sesi 60 menit kapasitas 1 hari ini dengan jam lokal benar, sesi pertama sedang berjalan', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctors = [nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch)];

    nearNowRun();

    expect(PracticeSchedule::query()->count())->toBe(2 + nearNowWeek($doctors[0])['blocks'] + nearNowWeek($doctors[1])['blocks'])
        ->and(AppointmentSession::query()->count())->toBe(10 + nearNowWeek($doctors[0])['count'] + nearNowWeek($doctors[1])['count']);
    foreach ($doctors as $doctor) {
        $schedule = PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', 1)->sole();
        expect($schedule->branch_id)->toEqual($branch->id)
            ->and($schedule->start_time)->toBe('14:00:00')
            ->and($schedule->end_time)->toBe('19:00:00')
            ->and($schedule->session_duration_minutes)->toEqual(60)
            ->and($schedule->default_capacity)->toEqual(1)
            ->and($schedule->is_active)->toBeTrue();

        $sessions = AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '<', '2026-11-16 17:00:00')->orderBy('starts_at')->get();
        expect($sessions->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all())
            ->toBe(['2026-11-16 07:00:00', '2026-11-16 08:00:00', '2026-11-16 09:00:00', '2026-11-16 10:00:00', '2026-11-16 11:00:00'])
            ->and($sessions->map(fn (AppointmentSession $session): string => $session->ends_at->toDateTimeString())->all())
            ->toBe(['2026-11-16 08:00:00', '2026-11-16 09:00:00', '2026-11-16 10:00:00', '2026-11-16 11:00:00', '2026-11-16 12:00:00'])
            ->and($sessions->map(fn (AppointmentSession $session): bool => ClinicClock::isSessionRunning($session->starts_at, $session->ends_at))->all())
            ->toBe([true, false, false, false, false]);
        foreach ($sessions as $session) {
            expect($session->state)->toBe(SessionState::Open)
                ->and($session->capacity)->toEqual(1)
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

it('D-233, D-235, D-393: jam dan hari memakai zona waktu cabang, termasuk pola minggu', function (string $timezone, string $utcNow, string $start, string $end, string $firstUtc, string $abbreviation, string $tomorrow) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $doctor = nearNowDoctorWithPair(Branch::factory()->withOpeningHours()->create(['timezone' => $timezone, 'name' => 'Cabang Uji Satu']));

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu', abbreviation: $abbreviation));
    expect($command->run())->toBe(0);

    $schedule = PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', 1)->sole();
    expect($schedule->start_time)->toBe($start)
        ->and($schedule->end_time)->toBe($end)
        ->and(nearNowStarts($doctor)[0])->toBe($firstUtc)
        ->and(nearNowTodayStarts($doctor, $timezone))->toHaveCount(5)
        ->and(AppointmentSession::query()->where('starts_at', '>=', nearNowTodayBounds($timezone)[1])->orderBy('starts_at')->first()?->starts_at->toDateTimeString())
        ->toBe(nearNowFirstWeekStartUtc($doctor, $timezone, CarbonImmutable::parse($tomorrow, $timezone)))
        ->and(AppointmentSession::query()->count())->toBe(5 + nearNowWeek($doctor)['count']);
})->with([
    'WITA 15:10' => ['Asia/Makassar', '2026-11-16 07:10:00', '15:00:00', '20:00:00', '2026-11-16 07:00:00', 'WITA', '2026-11-17'],
    'WIT 16:10' => ['Asia/Jayapura', '2026-11-16 07:10:00', '16:00:00', '21:00:00', '2026-11-16 07:00:00', 'WIT', '2026-11-17'],
    'Minggu 17:10 UTC = Senin 00:10 WIB' => ['Asia/Jakarta', '2026-11-15 17:10:00', '00:00:00', '05:00:00', '2026-11-15 17:00:00', 'WIB', '2026-11-17'],
]);

it('D-233: dokter tanpa pasangan dihubungkan ke cabang pilot aktif lalu dibuatkan jadwal dan sesi', function () {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $pilot = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Pilot Uji']);
    Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Lain']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('drg. Uji Satu: dihubungkan ke cabang pilot Cabang Pilot Uji.')
        ->expectsOutputToContain('drg. Uji Satu — Cabang Pilot Uji: 5 sesi baru (14:00–19:00 WIB).')
        ->assertSuccessful();

    $pair = DoctorBranch::query()->where('doctor_id', $doctor->id)->sole();
    expect($pair->branch_id)->toEqual($pilot->id)->and($pair->is_active)->toBeTrue()
        ->and(PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', 1)->sole()->branch_id)->toEqual($pilot->id)
        ->and(PracticeSchedule::query()->where('doctor_id', $doctor->id)->pluck('branch_id')->unique()->values()->all())->toEqual([$pilot->id])
        ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(5 + nearNowWeek($doctor)['count'])
        ->and(AppointmentSession::query()->first()?->hasActivePractice())->toBeTrue();
});

it('D-233: dokter dilewati dan dilaporkan, tanpa data baru, bila praktiknya tidak bisa dipakai', function (string $scenario, string $message) {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu', 'is_active' => $scenario !== 'dokter nonaktif']);
    match ($scenario) {
        'pasangan nonaktif' => nearNowPair($doctor, $branch, false),
        'cabang nonaktif' => nearNowPair($doctor, Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu', 'is_active' => false])),
        'pilot nonaktif' => Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Pilot Uji', 'is_active' => false]),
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
    'tanpa pasangan, cabang pilot nonaktif' => ['pilot nonaktif', 'drg. Uji Satu dilewati: belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'],
    'tanpa pasangan, cabang pilot tidak ada' => ['pilot tidak ada', 'drg. Uji Satu dilewati: belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'],
]);

it('D-233, D-235: dokter tanpa pasangan dihubungkan ke cabang pilot hanya bila ada sesi baru (hari ini atau minggu)', function (string $scenario, bool $expectPair) {
    config(['clinic.pilot_branch_name' => 'Cabang Pilot Uji']);
    $pilot = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Pilot Uji']);
    $doctor = Doctor::factory()->create();
    match ($scenario) {
        'hanya hari ini' => array_map(fn (string $date) => ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $pilot->id, 'date' => $date]),
            ['2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20', '2026-11-21', '2026-11-22']),
        'hanya minggu' => $this->travelTo(CarbonImmutable::parse('2026-11-16 16:40:00', 'UTC')),
        'pengecualian di tujuh tanggal' => array_map(fn (string $date) => ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $pilot->id, 'date' => $date]),
            ['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20', '2026-11-21', '2026-11-22']),
        default => AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $pilot->id, 'starts_at' => '2026-11-15 00:00:00', 'ends_at' => '2026-11-24 00:00:00']),
    };

    nearNowRun();

    expect(DoctorBranch::query()->count())->toBe($expectPair ? 1 : 0)
        ->and(PracticeSchedule::query()->count() > 0)->toBe($expectPair)
        ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->count() > ($scenario === 'semua slot bentrok' ? 1 : 0))->toBe($expectPair);
})->with([
    'sesi baru hanya hari ini' => ['hanya hari ini', true],
    'sesi baru hanya minggu (23:40 WIB)' => ['hanya minggu', true],
    'pengecualian di tujuh tanggal' => ['pengecualian di tujuh tanggal', false],
    'semua slot bentrok' => ['semua slot bentrok', false],
]);

it('D-233, D-235: pengecualian tanggal, cabang, atau dokter lain hanya memengaruhi tanggalnya sendiri', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair($branch);
    $other = nearNowDoctorWithPair($branch);
    $otherBranch = Branch::factory()->withOpeningHours()->create();
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2026-11-19']);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $otherBranch->id, 'date' => '2026-11-16']);
    ScheduleException::factory()->create(['doctor_id' => $other->id, 'branch_id' => $branch->id, 'date' => '2026-11-16']);

    nearNowRun();

    // Dokter dengan pengecualian Kamis kehilangan sesi Kamis saja; dokter dengan pengecualian hari ini kehilangan 5 sesi hari ini saja.
    expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(5 + nearNowWeek($doctor)['count'] - nearNowDayCount($doctor, 4))
        ->and(AppointmentSession::query()->where('doctor_id', $other->id)->count())->toBe(nearNowWeek($other)['count']);
});

it('D-233, D-229: memakai pasangan aktif pertama yang cabangnya aktif dan hanya satu cabang per dokter', function () {
    [$a, $b, $c, $d] = Branch::factory()->withOpeningHours()->count(4)->create();
    $inactiveBranch = Branch::factory()->withOpeningHours()->create(['is_active' => false]);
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
            ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->count())->toBe(5 + nearNowWeek($doctor)['count']);
    }
    expect(DoctorBranch::query()->where('doctor_id', $first->id)->where('branch_id', $a->id)->sole()->is_active)->toBeFalse();
});

it('D-233, D-235, D-393: dijalankan dua kali di jam yang sama tidak menambah jadwal atau sesi', function () {
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair($doctor, $branch);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2026-11-19']);
    nearNowRun();
    $schedules = PracticeSchedule::query()->orderBy('id')->get()->toArray();
    $sessions = AppointmentSession::query()->orderBy('id')->get()->toArray();
    // Hari libur pola tidak termasuk "tanggal dilewati"; tanggal praktik lain penuh, Kamis 19/11 pengecualian.
    $skipped = [];
    foreach (range(2, 7) as $isoDay) {
        if ($isoDay === 4) {
            $skipped[] = '19/11 (ada pengecualian jadwal)';
        } elseif (nearNowDayCount($doctor, $isoDay) > 0) {
            $skipped[] = nearNowWeekDate($isoDay)->format('d/m').' (semua slot sudah terisi sesi lain)';
        }
    }

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('drg. Uji Satu — Cabang Uji Satu: hari ini dilewati: semua slot sudah terisi sesi lain.')
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu', 0))
        ->expectsOutputToContain('drg. Uji Satu — tanggal dilewati: '.implode(', ', $skipped).'.')
        ->expectsOutputToContain('Sesi dibuat: 0; dokter dilewati: 0.')
        ->assertSuccessful();

    expect(PracticeSchedule::query()->orderBy('id')->get()->toArray())->toBe($schedules)
        ->and(AppointmentSession::query()->orderBy('id')->get()->toArray())->toBe($sessions);
});

it('D-100, D-233, D-393: slot hari ini yang bentrok dilewati dan sesi baru dibatasi sampai 5 per tanggal', function (array $existing, array $expectedNewStarts, bool $hasSchedule, string $message) {
    $other = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair();
    foreach ($existing as [$start, $end, $state]) {
        AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $other->id, 'starts_at' => $start, 'ends_at' => $end, 'state' => $state,
        ]);
    }

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain($message)
        ->assertSuccessful();

    $newStarts = array_values(array_diff(nearNowTodayStarts($doctor), array_map(fn (array $row): string => $row[0], $existing)));
    // Pola minggu selalu ikut dibuat; jadwal hari ini hanya bila ada sesi baru.
    expect($newStarts)->toBe($expectedNewStarts)
        ->and(count(nearNowTodayStarts($doctor)))->toBeLessThanOrEqual(5)
        ->and(PracticeSchedule::query()->count())->toBe(($hasSchedule ? 1 : 0) + nearNowWeek($doctor)['blocks']);
    if ($hasSchedule) {
        expect(PracticeSchedule::query()->where('day_of_week', 1)->sole()->start_time)->toBe('14:00:00');
    }
})->with([
    'satu slot sudah ada (cabang lain)' => [
        [['2026-11-16 08:00:00', '2026-11-16 09:00:00', SessionState::Open]],
        ['2026-11-16 07:00:00', '2026-11-16 09:00:00', '2026-11-16 10:00:00', '2026-11-16 11:00:00'], true,
        '4 sesi baru (14:00–19:00 WIB). 1 slot dilewati karena sudah ada sesi.',
    ],
    'tumpang sebagian dan dibatalkan tetap bentrok' => [
        [['2026-11-16 08:30:00', '2026-11-16 09:30:00', SessionState::Cancelled]],
        ['2026-11-16 07:00:00', '2026-11-16 10:00:00', '2026-11-16 11:00:00'], true,
        '3 sesi baru (14:00–19:00 WIB). 2 slot dilewati karena sudah ada sesi.',
    ],
    'tiga sesi pagi hari ini sudah ada: hanya dua sesi baru' => [
        [['2026-11-16 01:00:00', '2026-11-16 02:00:00', SessionState::Open], ['2026-11-16 02:00:00', '2026-11-16 03:00:00', SessionState::Open], ['2026-11-16 03:00:00', '2026-11-16 04:00:00', SessionState::Open]],
        ['2026-11-16 07:00:00', '2026-11-16 08:00:00'], true,
        '2 sesi baru (14:00–16:00 WIB). 3 slot tidak dibuat karena batas sesi per hari.',
    ],
    'semua slot bentrok' => [
        [['2026-11-16 06:50:00', '2026-11-16 12:10:00', SessionState::Open]],
        [], false,
        'dilewati: semua slot sudah terisi sesi lain.',
    ],
]);

it('D-233, D-393: jadwal identik yang sudah ada dipakai ulang tanpa diubah dan jadwal lain tidak disentuh', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair($branch);
    $identical = PracticeSchedule::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '14:00:00',
        'end_time' => '19:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 3, 'is_active' => false,
    ]);
    $unrelated = PracticeSchedule::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 3,
        'start_time' => '20:00:00', 'end_time' => '21:00:00']);
    $before = [$identical->fresh()?->toArray(), $unrelated->fresh()?->toArray()];

    nearNowRun();

    expect(PracticeSchedule::query()->count())->toBe(2 + nearNowWeek($doctor)['blocks'])
        ->and([$identical->fresh()?->toArray(), $unrelated->fresh()?->toArray()])->toBe($before)
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->count())->toBe(5)
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->pluck('capacity')->unique()->values()->all())->toEqual([1]);
});

it('D-233, D-393: sesi hari ini yang berakhir lewat tengah malam lokal tidak dibuat', function (string $utcNow, array $expectedStarts, ?string $scheduleStart, ?string $scheduleEnd) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $doctor = nearNowDoctorWithPair();

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class]);
    if ($expectedStarts === []) {
        $command->expectsOutputToContain('hari ini dilewati: terlalu dekat tengah malam.');
    }
    // PendingCommand baru berjalan saat run()/dibuang; panggil run() agar data sudah ada sebelum dicek.
    expect($command->run())->toBe(0)
        ->and(nearNowTodayStarts($doctor))->toBe($expectedStarts)
        ->and(PracticeSchedule::query()->where('day_of_week', nearNowTodayBounds()[0])->get()->map(fn (PracticeSchedule $schedule): array => [$schedule->start_time, $schedule->end_time])->all())
        ->toBe($scheduleStart === null ? [] : [[$scheduleStart, $scheduleEnd]]);
})->with([
    '21:30 WIB' => ['2026-11-16 14:30:00', ['2026-11-16 14:00:00', '2026-11-16 15:00:00'], '21:00:00', '23:00:00'],
    '22:50 WIB' => ['2026-11-16 15:50:00', ['2026-11-16 15:00:00'], '22:00:00', '23:00:00'],
    '23:00 WIB tepat' => ['2026-11-16 16:00:00', [], null, null],
    '23:40 WIB' => ['2026-11-16 16:40:00', [], null, null],
    '00:00 WIB hari baru' => ['2026-11-16 17:00:00', ['2026-11-16 17:00:00', '2026-11-16 18:00:00', '2026-11-16 19:00:00', '2026-11-16 20:00:00', '2026-11-16 21:00:00'], '00:00:00', '05:00:00'],
]);

it('D-206, D-233, D-394: di production tidak ada query dan tidak ada data tertulis', function (string $environment) {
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
        ->expectsOutputToContain('Seeder uji jadwal hanya berjalan di local/testing/staging; tidak ada yang diubah.')
        ->assertSuccessful();
    expect(PracticeSchedule::query()->count())->toBe(0)->and(AppointmentSession::query()->count())->toBe(0);
})->with(['production']);

it('D-394: di staging seeder membuat jadwal dan sesi seperti di local/testing', function () {
    app()['env'] = 'staging';
    $doctor = nearNowDoctorWithPair();

    nearNowRun();

    expect(nearNowTodayStarts($doctor))->toHaveCount(5)
        ->and(AppointmentSession::query()->count())->toBe(5 + nearNowWeek($doctor)['count']);
});

it('D-233: tanpa audit, notifikasi, pasien, atau pendaftaran, dan data lama tidak berubah', function () {
    Notification::fake();
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair($branch);
    $doctor->update(['late_after_minutes' => 30]);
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

it('D-233, D-236, D-393: ringkasan konsol menghitung sesi dibuat (hari ini + minggu) dan dokter dilewati (tidak diproses)', function () {
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair($doctor, $branch);
    Doctor::factory()->create(['display_name' => 'drg. Uji Dua', 'is_active' => false]);

    $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain('drg. Uji Satu — Cabang Uji Satu: 5 sesi baru (14:00–19:00 WIB).')
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu'))
        ->expectsOutputToContain('Sesi dibuat: '.(5 + nearNowWeek($doctor)['count']).'; dokter dilewati: 1.')
        ->assertSuccessful();
});

it('D-393: enam hari berikutnya mengikuti pola mingguan dokter (blok, jam, libur), hari ke-7 tidak dibuat', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctors = [nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch)];

    nearNowRun();

    foreach ($doctors as $doctor) {
        expect(PracticeSchedule::query()->where('doctor_id', $doctor->id)->count())->toBe(1 + nearNowWeek($doctor)['blocks'])
            ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '>=', '2026-11-22 17:00:00')->count())->toBe(0);
        foreach (range(2, 7) as $isoDay) {
            $date = nearNowWeekDate($isoDay);
            $dayStarts = AppointmentSession::query()->where('doctor_id', $doctor->id)
                ->where('starts_at', '>=', ClinicClock::toUtc($date)->toDateTimeString())->where('starts_at', '<', ClinicClock::toUtc($date->addDay())->toDateTimeString())
                ->orderBy('starts_at')->get();
            $expectedStarts = [];
            foreach (nearNowProfile($doctor)['days'][$isoDay] as [$start, $count]) {
                $schedule = PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', $isoDay)->where('start_time', $start.':00')->sole();
                expect($schedule->branch_id)->toEqual($branch->id)
                    ->and($schedule->end_time)->toBe(CarbonImmutable::parse($start)->addHours($count)->format('H:i:s'))
                    ->and($schedule->session_duration_minutes)->toEqual(60)
                    ->and($schedule->default_capacity)->toEqual(1)
                    ->and($schedule->is_active)->toBeTrue()
                    ->and(AppointmentSession::query()->where('practice_schedule_id', $schedule->id)->count())->toBe($count);
                foreach (range(0, $count - 1) as $hour) {
                    $expectedStarts[] = ClinicClock::toUtc($date->setTimeFromTimeString($start)->addHours($hour))->toDateTimeString();
                }
            }
            expect($dayStarts->map(fn (AppointmentSession $session): string => $session->starts_at->toDateTimeString())->all())->toBe($expectedStarts)
                ->and(PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', $isoDay)->count())->toBe(count(nearNowProfile($doctor)['days'][$isoDay]));
            foreach ($dayStarts as $session) {
                expect($session->state)->toBe(SessionState::Open)
                    ->and($session->ends_at->diffInMinutes($session->starts_at, true))->toEqual(60)
                    ->and($session->capacity)->toEqual(1)
                    ->and($session->queue_version)->toEqual(0)
                    ->and($session->current_appointment_id)->toBeNull();
            }
        }
    }
});

it('D-393: tidak ada dokter dengan lebih dari 5 sesi pada satu tanggal lokal (termasuk hari ini) dan semua sesi berkuota 1', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctors = [nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch)];

    nearNowRun();

    $perDate = AppointmentSession::query()->get()
        ->countBy(fn (AppointmentSession $session): string => $session->doctor_id.'|'.ClinicClock::toBranchTimezone($session->starts_at, 'Asia/Jakarta')->toDateString());
    expect($perDate->max())->toBeLessThanOrEqual(5)
        ->and($perDate->get($doctors[0]->id.'|2026-11-16'))->toBe(5)
        ->and(AppointmentSession::query()->pluck('capacity')->unique()->values()->all())->toEqual([1])
        ->and(PracticeSchedule::query()->pluck('default_capacity')->unique()->values()->all())->toEqual([1])
        ->and(PracticeSchedule::query()->pluck('session_duration_minutes')->unique()->values()->all())->toEqual([60]);
});

it('D-393: variasi pola — tiap dokter punya hari libur, jumlah sesi per hari tidak seragam, dan jam praktik berbeda antar dokter', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctors = [nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch), nearNowDoctorWithPair($branch)];

    nearNowRun();

    $firstThursdayStarts = [];
    foreach ($doctors as $doctor) {
        $perDate = [];
        foreach (range(0, 6) as $offset) {
            $date = CarbonImmutable::parse('2026-11-16', 'Asia/Jakarta')->addDays($offset);
            $perDate[$date->toDateString()] = AppointmentSession::query()->where('doctor_id', $doctor->id)
                ->where('starts_at', '>=', ClinicClock::toUtc($date)->toDateTimeString())->where('starts_at', '<', ClinicClock::toUtc($date->addDay())->toDateTimeString())->count();
        }
        $practiceCounts = array_filter($perDate);
        expect(count($perDate) - count($practiceCounts))->toBeGreaterThanOrEqual(1)
            ->and(count(array_unique($practiceCounts)))->toBeGreaterThan(1);
        $firstThursdayStarts[] = AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '>=', '2026-11-18 17:00:00')
            ->orderBy('starts_at')->firstOrFail()->starts_at->toDateTimeString();
    }
    expect(array_unique($firstThursdayStarts))->toHaveCount(3);
});

it('D-393: sesi lama yang tidak bentrok pada satu tanggal minggu ikut dihitung dalam batas sesi tanggal itu', function () {
    $other = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair();
    // Kamis 19/11 05:00–08:00 WIB: di luar jam pola ketiga profil.
    foreach (['2026-11-18 22:00:00', '2026-11-18 23:00:00', '2026-11-19 00:00:00'] as $start) {
        AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $other->id, 'starts_at' => $start,
            'ends_at' => CarbonImmutable::parse($start, 'UTC')->addHour()->toDateTimeString()]);
    }

    nearNowRun();

    expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', '>=', '2026-11-18 17:00:00')->where('starts_at', '<', '2026-11-19 17:00:00')->count())
        ->toBe(max(3, nearNowDayCount($doctor, 4)));
});

it('D-235, D-393: sesi terakhir minggu dapat didaftari dan masih dalam horizon pendaftaran', function () {
    $doctor = nearNowDoctorWithPair();
    $patient = Patient::factory()->create();

    nearNowRun();

    $session = AppointmentSession::query()->where('doctor_id', $doctor->id)->orderByDesc('starts_at')->firstOrFail();
    expect($session->starts_at->greaterThanOrEqualTo(CarbonImmutable::parse('2026-11-19 17:00:00', 'UTC')))->toBeTrue()
        ->and($session->hasActivePractice())->toBeTrue()
        ->and($session->starts_at->lessThan($session->bookingHorizonEndsAt()))->toBeTrue()
        ->and(fn () => app(EnsureAppointmentSessionAvailable::class)->handle($patient, $session))->not->toThrow(ValidationException::class);
});

it('D-235, D-393: pengecualian jadwal hanya melewati tanggalnya, tanggal lain tetap dibuat', function (string $date, int $isoDay) {
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair($doctor, $branch);
    ScheduleException::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => $date]);
    $isToday = $isoDay === 1;
    $weekCount = nearNowWeek($doctor)['count'] - ($isToday ? 0 : nearNowDayCount($doctor, $isoDay));
    $total = $weekCount + ($isToday ? 0 : 5);
    $message = $isToday
        ? 'drg. Uji Satu — Cabang Uji Satu: hari ini dilewati: ada pengecualian jadwal.'
        : 'drg. Uji Satu — tanggal dilewati: 19/11 (ada pengecualian jadwal).';

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain($message)
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu', $weekCount))
        ->expectsOutputToContain("Sesi dibuat: {$total}; dokter dilewati: 0.");
    expect($command->run())->toBe(0);

    $dayStartUtc = CarbonImmutable::parse($date, 'Asia/Jakarta')->setTimezone('UTC');
    expect(AppointmentSession::query()->count())->toBe($total)
        ->and(AppointmentSession::query()->where('starts_at', '>=', $dayStartUtc->toDateTimeString())->where('starts_at', '<', $dayStartUtc->addDay()->toDateTimeString())->count())->toBe(0)
        ->and(PracticeSchedule::query()->where('day_of_week', $isoDay)->count())->toBe(0)
        ->and(PracticeSchedule::query()->count())->toBe(nearNowWeek($doctor)['blocks'] - ($isToday ? 0 : count(nearNowProfile($doctor)['days'][$isoDay])) + ($isToday ? 0 : 1));
})->with([
    'tanggal minggu (Kamis 19 Nov)' => ['2026-11-19', 4],
    'hari ini (Senin 16 Nov)' => ['2026-11-16', 1],
]);

it('D-235, D-393: minggu dihitung dari tanggal lokal cabang, juga saat hari ini nol sesi atau UTC masih hari sebelumnya', function (string $utcNow, int $todayCount) {
    $this->travelTo(CarbonImmutable::parse($utcNow, 'UTC'));
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair($doctor, Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']));
    $practiceDays = array_keys(array_filter(array_slice(nearNowProfile($doctor)['days'], 1, null, true)));
    $lastDay = nearNowWeekDate(max($practiceDays));
    $lastDayBlocks = nearNowProfile($doctor)['days'][max($practiceDays)];
    $lastBlock = $lastDayBlocks[count($lastDayBlocks) - 1];

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu'));
    expect($command->run())->toBe(0);

    expect(nearNowTodayStarts($doctor))->toHaveCount($todayCount)
        ->and(AppointmentSession::query()->count())->toBe($todayCount + nearNowWeek($doctor)['count'])
        ->and(AppointmentSession::query()->where('starts_at', '>=', '2026-11-16 17:00:00')->orderBy('starts_at')->first()?->starts_at->toDateTimeString())
        ->toBe(nearNowFirstWeekStartUtc($doctor, 'Asia/Jakarta', CarbonImmutable::parse('2026-11-17', 'Asia/Jakarta')))
        ->and(AppointmentSession::query()->orderByDesc('ends_at')->first()?->ends_at->toDateTimeString())
        ->toBe(ClinicClock::toUtc($lastDay->setTimeFromTimeString($lastBlock[0])->addHours($lastBlock[1]))->toDateTimeString())
        ->and(PracticeSchedule::query()->where('day_of_week', '>', 1)->distinct()->orderBy('day_of_week')->pluck('day_of_week')->map(fn ($day): int => (int) $day)->all())->toBe($practiceDays);
})->with([
    '23:40 WIB: hari ini 0 sesi' => ['2026-11-16 16:40:00', 0],
    '00:10 WIB (UTC masih Minggu)' => ['2026-11-15 17:10:00', 5],
]);

it('D-235, D-393: sesi lama yang bentrok pada satu tanggal minggu hanya melewati slot itu', function () {
    $other = Branch::factory()->withOpeningHours()->create();
    $branch = Branch::factory()->withOpeningHours()->create(['name' => 'Cabang Uji Satu']);
    $doctor = Doctor::factory()->create(['display_name' => 'drg. Uji Satu']);
    nearNowPair($doctor, $branch);
    $thursdayStart = nearNowProfile($doctor)['days'][4][0][0];
    $slotStart = ClinicClock::toUtc(nearNowWeekDate(4)->setTimeFromTimeString($thursdayStart));
    $existing = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $other->id, 'starts_at' => $slotStart->toDateTimeString(), 'ends_at' => $slotStart->addHour()->toDateTimeString(), 'state' => SessionState::Cancelled]);
    $weekCount = nearNowWeek($doctor)['count'] - 1;

    $command = $this->artisan('db:seed', ['--class' => NearNowScheduleSeeder::class])
        ->expectsOutputToContain(nearNowWeekLine($doctor, 'Cabang Uji Satu', $weekCount).' 1 slot dilewati karena sudah ada sesi.')
        ->expectsOutputToContain('Sesi dibuat: '.(5 + $weekCount).'; dokter dilewati: 0.');
    expect($command->run())->toBe(0);

    $thursday = PracticeSchedule::query()->where('day_of_week', 4)->where('start_time', $thursdayStart.':00')->sole();
    expect(AppointmentSession::query()->where('practice_schedule_id', $thursday->id)->count())->toBe(nearNowProfile($doctor)['days'][4][0][1] - 1)
        ->and(AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', $slotStart->toDateTimeString())->count())->toBe(1)
        ->and($existing->fresh()?->practice_schedule_id)->toBeNull();
});

it('D-235, D-393: jadwal pola identik yang nonaktif dipakai ulang tanpa diaktifkan', function () {
    $branch = Branch::factory()->withOpeningHours()->create();
    $doctor = nearNowDoctorWithPair($branch);
    [$start, $count] = nearNowProfile($doctor)['days'][4][0];
    $identical = PracticeSchedule::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 4, 'start_time' => $start.':00',
        'end_time' => CarbonImmutable::parse($start)->addHours($count)->format('H:i:s'), 'session_duration_minutes' => 60, 'default_capacity' => 3, 'is_active' => false,
    ]);
    $before = $identical->fresh()?->toArray();

    nearNowRun();

    expect($identical->fresh()?->toArray())->toBe($before)
        ->and(PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('day_of_week', 4)->count())->toBe(count(nearNowProfile($doctor)['days'][4]))
        ->and(PracticeSchedule::query()->count())->toBe(1 + nearNowWeek($doctor)['blocks'])
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->count())->toBe($count)
        ->and(AppointmentSession::query()->where('practice_schedule_id', $identical->id)->pluck('capacity')->unique()->values()->all())->toEqual([1]);
});

it('PK-25, D-644: sesi seeder mengingat slotnya; sesi yang digeser tidak dibuat ulang oleh seeder maupun generator', function () {
    $doctor = nearNowDoctorWithPair();
    nearNowRun();
    foreach (AppointmentSession::query()->get() as $session) {
        expect($session->issued_starts_at?->equalTo($session->starts_at))->toBeTrue()->and($session->issued_ends_at?->equalTo($session->ends_at))->toBeTrue();
    }
    $count = AppointmentSession::query()->count();
    // Sesi pola pertama sesudah hari ini dipindah ke Minggu 22/11 20.00 WIB, hari libur semua profil.
    $session = AppointmentSession::query()->where('starts_at', '>=', nearNowTodayBounds()[1])->orderBy('starts_at')->firstOrFail();
    $slotStart = $session->starts_at->toDateTimeString();
    $session->update(['starts_at' => '2026-11-22 13:00:00', 'ends_at' => '2026-11-22 14:00:00']);

    nearNowRun();

    expect(AppointmentSession::query()->count())->toBe($count);
    config(['clinic.booking_horizon_months' => 0]);
    $this->travelTo(CarbonImmutable::parse($slotStart, 'UTC')->subHour());
    app(GenerateSessions::class)->handle();
    expect(AppointmentSession::query()->where('doctor_id', $doctor->id)->where('starts_at', $slotStart)->count())->toBe(0);
});

it('D-233: DatabaseSeeder tidak memanggil seeder ini', function () {
    app()['env'] = 'local';

    $this->seed(DatabaseSeeder::class);

    expect(Doctor::query()->count())->toBeGreaterThan(0)
        ->and(PracticeSchedule::query()->count())->toBe(0)
        ->and(AppointmentSession::query()->count())->toBe(0);
});
