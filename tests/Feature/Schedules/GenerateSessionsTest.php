<?php

use App\Actions\Schedules\GenerateSessions;
use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;

beforeEach(function () {
    // Senin 9 November 00.30 WIB, 01.30 WITA, 02.30 WIT: sebelum semua slot hari itu, karena slot lewat tidak terbit (D-504).
    $this->travelTo(CarbonImmutable::parse('2026-11-08 17:30:00', 'UTC'));
    // Kasus lokal mengisolasi satu tanggal; TC-46 menguji horizon tersendiri.
    config(['clinic.booking_horizon_months' => 0]);
    $this->doctor = Doctor::factory()->create();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
});

it('TC-15, SCHED-05/13: memotong blok sesuai durasi dan mengabaikan sisa yang lebih pendek', function (string $endTime, int $duration, array $expectedTimes) {
    $this->schedule->update(['end_time' => $endTime, 'session_duration_minutes' => $duration, 'default_capacity' => 9]);

    expect(app(GenerateSessions::class)->handle())->toBe(count($expectedTimes));
    $sessions = AppointmentSession::query()->orderBy('starts_at')->get();
    expect($sessions->map(fn (AppointmentSession $session): array => [
        $session->starts_at->format('H:i'), $session->ends_at->format('H:i'),
    ])->all())->toBe($expectedTimes);
    foreach ($sessions as $session) {
        expect($session->doctor_id)->toBe($this->doctor->id)
            ->and($session->branch_id)->toBe($this->branch->id)
            ->and($session->practice_schedule_id)->toBe($this->schedule->id)
            ->and($session->capacity)->toBe(9)
            ->and($session->state)->toBe(SessionState::Open)
            ->and($session->queue_version)->toBe(0)
            ->and($session->current_appointment_id)->toBeNull()
            ->and($session->created_at->toDateTimeString())->toBe('2026-11-08 17:30:00')
            ->and($session->updated_at->toDateTimeString())->toBe('2026-11-08 17:30:00');
    }
})->with([
    'sisa sepuluh menit' => ['10:10:00', 30, [['01:00', '01:30'], ['01:30', '02:00'], ['02:00', '02:30'], ['02:30', '03:00']]],
    'durasi empat puluh lima menit' => ['10:10:00', 45, [['01:00', '01:45'], ['01:45', '02:30']]],
    'akhir tepat' => ['09:00:00', 60, [['01:00', '02:00']]],
    'blok lebih pendek dari durasi' => ['09:00:00', 61, []],
    'durasi minimal satu menit' => ['08:03:00', 1, [['01:00', '01:01'], ['01:01', '01:02'], ['01:02', '01:03']]],
]);

it('TC-15, D-98: mengubah jam lokal WIB WITA WIT ke UTC termasuk tanggal sebelumnya', function (string $timezone, string $startsAt) {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 17:30:00', 'UTC'));
    $this->branch->update(['timezone' => $timezone]);
    $this->schedule->update(['end_time' => '08:30:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(1);
    $session = AppointmentSession::query()->sole();
    expect($session->starts_at->toDateTimeString())->toBe($startsAt)
        ->and($session->ends_at->toDateTimeString())->toBe(CarbonImmutable::parse($startsAt, 'UTC')->addMinutes(30)->toDateTimeString());
})->with([
    'WIB' => ['Asia/Jakarta', '2026-11-09 01:00:00'],
    'WITA' => ['Asia/Makassar', '2026-11-09 00:00:00'],
    'WIT' => ['Asia/Jayapura', '2026-11-08 23:00:00'],
]);

it('TC-15, D-98: hari ini memakai tanggal cabang yang dapat berbeda dari tanggal klinik', function (string $timezone, int $expectedCount) {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 16:30:00', 'UTC'));
    $this->branch->update(['timezone' => $timezone]);

    expect(app(GenerateSessions::class)->handle())->toBe($expectedCount);
    $this->assertDatabaseCount('appointment_sessions', $expectedCount);
})->with([
    'WIB masih Minggu' => ['Asia/Jakarta', 0],
    'WITA sudah Senin' => ['Asia/Makassar', 4],
    'WIT sudah Senin' => ['Asia/Jayapura', 4],
]);

it('TC-15, PK-25, D-504: sesi hari ini yang jam mulai dan selesainya sudah lewat tidak terbit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-09 06:00:00', 'UTC'));

    expect(app(GenerateSessions::class)->handle())->toBe(0);
    $this->assertDatabaseCount('appointment_sessions', 0);
});

it('TC-15, SCHED-04, D-98: pengecualian hanya memblokir dokter cabang dan tanggal lokal yang sama', function (string $scope, int $expectedCount) {
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    ScheduleException::factory()->create([
        'doctor_id' => $scope === 'doctor' ? Doctor::factory()->create()->id : $this->doctor->id,
        'branch_id' => $scope === 'branch' ? Branch::factory()->withOpeningHours()->create()->id : $this->branch->id,
        'date' => $scope === 'date' ? '2026-11-08' : '2026-11-09',
    ]);

    expect(app(GenerateSessions::class)->handle())->toBe($expectedCount);
    $this->assertDatabaseCount('appointment_sessions', $expectedCount);
})->with([
    'pasangan dan tanggal cocok' => ['same', 0],
    'dokter berbeda' => ['doctor', 4],
    'cabang berbeda' => ['branch', 4],
    'tanggal UTC bukan tanggal lokal' => ['date', 4],
]);

it('TC-15, SCHED-11, D-98: tidak menerbitkan bila jadwal dokter cabang atau praktik nonaktif maupun praktik hilang', function (string $inactive) {
    match ($inactive) {
        'schedule' => $this->schedule->update(['is_active' => false]),
        'doctor' => $this->doctor->update(['is_active' => false]),
        'branch' => $this->branch->update(['is_active' => false]),
        'practice' => $this->practice->update(['is_active' => false]),
        'missing' => $this->practice->delete(),
    };

    expect(app(GenerateSessions::class)->handle())->toBe(0);
    $this->assertDatabaseCount('appointment_sessions', 0);
})->with(['schedule', 'doctor', 'branch', 'practice', 'missing']);

it('D-98: praktik aktif tetap terbit tanpa filter tambahan status akun atau onboarding', function () {
    $this->doctor->user()->update(['account_status' => AccountStatus::Inactive]);

    expect(app(GenerateSessions::class)->handle())->toBe(4);
    $this->assertDatabaseCount('appointment_sessions', 4);
});

it('TC-15, DL-25: pengulangan idempoten mempertahankan ID atribut dan timestamp serta mengembalikan nol', function () {
    expect(app(GenerateSessions::class)->handle())->toBe(4);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $this->travel(1)->hours();

    expect(app(GenerateSessions::class)->handle())->toBe(0)
        ->and(AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before);
});

it('TC-15, SCHED-12, D-98: sesi lama beserta pendaftar dan pointer tidak diubah setelah jadwal diedit', function (AppointmentStatus $status) {
    expect(app(GenerateSessions::class)->handle())->toBe(4);
    $session = AppointmentSession::query()->orderBy('starts_at')->firstOrFail();
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    $session->update(['state' => SessionState::Closed, 'queue_version' => 7, 'current_appointment_id' => $appointment->id]);
    $beforeSessions = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $beforeAppointment = $appointment->refresh()->getRawOriginal();
    $this->schedule->update(['end_time' => '09:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 1]);
    $this->travel(1)->hours();

    expect(app(GenerateSessions::class)->handle())->toBe(0)
        ->and(AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($beforeSessions)
        ->and($appointment->fresh()->getRawOriginal())->toBe($beforeAppointment);
})->with(AppointmentStatus::cases());

it('D-98: opsi hapus terbit ulang ditunda sehingga sesi kosong lama tetap utuh', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 17:30:00', 'UTC'));
    expect(app(GenerateSessions::class)->handle())->toBe(4);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $this->schedule->update(['start_time' => '10:00:00', 'end_time' => '11:00:00', 'default_capacity' => 8]);

    expect(app(GenerateSessions::class)->handle())->toBe(2)
        ->and(AppointmentSession::query()->orderBy('id')->limit(4)->get()->map->getRawOriginal()->all())->toBe($before);
    $this->assertDatabaseCount('appointment_sessions', 6);
});

// PK-22, D-642: slot 08.30-09.00 WIB beririsan dengan sesi manual 08.00-08.45 yang tidak Dibatalkan, jadi ikut dilewati.
// PK-25, D-644: sesi manual Dibatalkan tidak menahan slot berjam mulai sama yang belum pernah terbit.
it('TC-15, DL-25, D-98, D-642, D-644: generator mempertahankan sesi manual lintas cabang dalam semua state', function (SessionState $state) {
    $expectedCount = $state === SessionState::Cancelled ? 4 : 2;
    $manual = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => Branch::factory()->withOpeningHours()->create()->id,
        'starts_at' => '2026-11-09 01:00:00', 'ends_at' => '2026-11-09 01:45:00',
        'capacity' => 11, 'state' => $state, 'queue_version' => 9,
    ]);
    $before = $manual->refresh()->getRawOriginal();

    expect(app(GenerateSessions::class)->handle())->toBe($expectedCount)
        ->and($manual->fresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_sessions', $expectedCount + 1);
})->with(SessionState::cases());

it('TC-15, D-98: benturan jadwal memilih ID terkecil dan jumlah hanya menghitung insert yang berhasil', function () {
    $otherBranch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id,
        'start_time' => '09:00:00', 'end_time' => '11:00:00', 'default_capacity' => 12,
    ]);

    expect(app(GenerateSessions::class)->handle())->toBe(4)
        ->and(AppointmentSession::query()->pluck('practice_schedule_id')->unique()->all())->toBe([$this->schedule->id]);
});

it('TC-46, SCHED-05, D-98: mencakup semua tanggal sampai dua belas bulan inklusif tanpa terbit sebelum atau sesudah rentang', function () {
    config(['clinic.booking_horizon_months' => 12]);
    $this->schedule->update(['end_time' => '08:30:00']);
    foreach (range(2, 7) as $weekday) {
        PracticeSchedule::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'day_of_week' => $weekday, 'end_time' => '08:30:00',
        ]);
    }

    expect(app(GenerateSessions::class)->handle())->toBe(366);
    $sessions = AppointmentSession::query()->orderBy('starts_at')->get();
    expect($sessions->first()->starts_at->toDateTimeString())->toBe('2026-11-09 01:00:00')
        ->and($sessions->last()->starts_at->toDateTimeString())->toBe('2027-11-09 01:00:00');
    $this->assertDatabaseMissing('appointment_sessions', ['starts_at' => '2026-11-08 01:00:00']);
    $this->assertDatabaseMissing('appointment_sessions', ['starts_at' => '2027-11-10 01:00:00']);
});

it('TC-46, D-98: batas dua belas bulan memakai tanggal lokal WITA WIT saat klinik masih sehari sebelumnya', function (string $timezone, string $lastStart) {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 16:30:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 12]);
    $this->branch->update(['timezone' => $timezone]);
    $this->schedule->update(['day_of_week' => 2, 'end_time' => '08:30:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(53)
        ->and(AppointmentSession::query()->orderByDesc('starts_at')->firstOrFail()->starts_at->toDateTimeString())->toBe($lastStart);
})->with([
    'WITA' => ['Asia/Makassar', '2027-11-09 00:00:00'],
    'WIT' => ['Asia/Jayapura', '2027-11-08 23:00:00'],
]);

it('TC-46, D-98: horizon membaca config dan menjepit akhir bulan serta tahun kabisat tanpa overflow', function (string $now, int $months, int $weekday, string $lastStart, int $expectedCount) {
    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
    config(['clinic.booking_horizon_months' => $months]);
    $this->schedule->update(['day_of_week' => $weekday, 'end_time' => '08:30:00']);

    expect(app(GenerateSessions::class)->handle())->toBe($expectedCount)
        ->and(AppointmentSession::query()->orderByDesc('starts_at')->firstOrFail()->starts_at->toDateTimeString())->toBe($lastStart);
})->with([
    'akhir Januari menjadi akhir Februari' => ['2027-01-30 17:30:00', 1, 7, '2027-02-28 01:00:00', 5],
    '29 Februari menjadi 28 Februari' => ['2028-02-29 06:00:00', 12, 3, '2029-02-28 01:00:00', 53],
]);
