<?php

use App\Actions\Schedules\SavePracticeSchedule;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\BranchSessionQuota;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

// PK-23 (domains/03-schedule-sessions/spec.md §4 "Lama sesi dan jam praktik"; D-647): lama sesi tidak melebihi jam praktik jadwal,
// dan sesi manual di luar blok jadwal dokter tidak melebihi lama jam buka cabang pada tanggal itu.

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay()); // Minggu; 10 November 2036 = Senin
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // toleransi terisi agar tidak ikut diuji di sini
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    $this->openWeekly = fn (string $opens = '08:00', string $closes = '12:00', ?Branch $branch = null) => BranchOpeningHour::factory()->create([
        'branch_id' => ($branch ?? $this->branch)->id, 'day_of_week' => 1, 'opens_at' => $opens, 'closes_at' => $closes,
    ]);
    // PK-58, D-674: jadwal mingguan hanya diterima di dalam jam buka cabang; tes jadwal di sini menilai lama sesi, jadi jam buka tujuh hari 00.00–23.59 dilengkapi (data, bukan harapan).
    $this->openAllDays = fn () => collect(range(1, 7))->each(fn (int $day) => BranchOpeningHour::factory()->create([
        'branch_id' => $this->branch->id, 'day_of_week' => $day, 'opens_at' => '00:00', 'closes_at' => '23:59',
    ]));
    $this->scheduleAttributes = fn (array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1,
        'start_time' => '09:00', 'end_time' => '12:00', 'session_duration_minutes' => 30, 'default_capacity' => 5,
    ], $changes);
    $this->sessionAttributes = fn (string $start, string $end, array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'date' => '2036-11-10', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ], $changes);
    $this->actingAs($this->owner);
});

// ------------------------------------------------------------------ jadwal mingguan

it('PK-23, D-647: jadwal 09.00–12.00 menerima durasi 180 menit dan menolak 181 pada session_duration_minutes', function (int $duration, bool $accepted) {
    ($this->openAllDays)();
    $response = $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['session_duration_minutes' => $duration]));

    if ($accepted) {
        $response->assertRedirect();
        expect(PracticeSchedule::query()->sole()->session_duration_minutes)->toBe($duration);

        return;
    }
    $response->assertUnprocessable()->assertJsonValidationErrors(['session_duration_minutes'])
        ->assertJsonPath('errors.session_duration_minutes.0', 'Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.');
    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([[180, true], [181, false]]);

it('PK-23, D-647: ubah jam saja dinilai dari nilai akhir: durasi tersimpan 240 menit ditolak saat jam diperpendek', function (array $changes, ?string $message) {
    ($this->openAllDays)();
    $schedule = PracticeSchedule::factory()->create(($this->scheduleAttributes)([
        'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 240,
    ]));

    $response = $this->patchJson(route('staff.schedules.update', $schedule), $changes);

    if ($message === null) {
        $response->assertRedirect();
        expect($schedule->refresh()->getRawOriginal('end_time'))->toBe('13:00:00');

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors.session_duration_minutes.0', $message);
    expect($schedule->refresh()->getRawOriginal('start_time'))->toBe('08:00:00')->and($schedule->getRawOriginal('end_time'))->toBe('12:00:00');
})->with([
    'jam selesai maju satu menit' => [['end_time' => '11:59'], 'Durasi sesi maksimal 239 menit, sepanjang jam praktik jadwal ini.'],
    'jam mulai mundur' => [['start_time' => '09:00'], 'Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.'],
    'jam diperpanjang' => [['end_time' => '13:00'], null],
]);

it('PK-23, D-647: ubah kuota atau nonaktifkan jadwal lama yang durasinya sudah melebihi jam praktik tidak dinilai ulang', function (array $changes) {
    $schedule = PracticeSchedule::factory()->create(($this->scheduleAttributes)([
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 240,
    ]));

    $this->patchJson(route('staff.schedules.update', $schedule), $changes)->assertRedirect();

    expect($schedule->refresh()->session_duration_minutes)->toBe(240);
})->with([[['default_capacity' => 7]], [['is_active' => false]]]);

it('PK-23, D-647: pemeriksaan ada di Action: SavePracticeSchedule menolak durasi di atas jam praktik dengan galat pada session_duration_minutes', function () {
    $save = fn () => app(SavePracticeSchedule::class)->handle(null, ($this->scheduleAttributes)(['session_duration_minutes' => 181]), $this->owner);

    expect($save)->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toBe(['session_duration_minutes' => ['Durasi sesi maksimal 180 menit, sepanjang jam praktik jadwal ini.']]);
    });
    $this->assertDatabaseCount('practice_schedules', 0);
});

it('PK-23, D-647: durasi sama dengan jam praktik (satu sesi penuh) diterima dan satu menit lebih ditolak pada jadwal berjam 08.00–08.45', function () {
    ($this->openAllDays)();
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '08:00', 'end_time' => '08:45', 'session_duration_minutes' => 45]))
        ->assertRedirect();
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['day_of_week' => 2, 'start_time' => '08:00', 'end_time' => '08:45', 'session_duration_minutes' => 46]))
        ->assertUnprocessable()->assertJsonPath('errors.session_duration_minutes.0', 'Durasi sesi maksimal 45 menit, sepanjang jam praktik jadwal ini.');
    $this->assertDatabaseCount('practice_schedules', 1);
});

// ------------------------------------------------------------------ sesi manual

it('PK-23, D-647, PK-58: sesi manual di dalam blok jadwal aktif tidak dibatasi lama jam buka (tanpa galat end_time), tetapi letaknya di luar jam buka ditolak pada start_time', function () {
    ($this->openWeekly)('08:00', '10:00'); // jam buka hanya 120 menit
    // Satu slot 08.00–12.00 yang sudah terbit lalu dibatalkan: jamnya bebas untuk sesi pengganti (PK-25) dan sesi itu berada di dalam blok.
    $schedule = PracticeSchedule::factory()->create(($this->scheduleAttributes)([
        'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 240,
    ]));
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'practice_schedule_id' => $schedule->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 05:00:00', 'state' => SessionState::Cancelled,
    ]);

    // PK-58 (03-schedule-sessions/spec.md §Jam buka cabang dan horizon sesi, D-503, D-675): lama sesi tetap dibatasi blok, bukan jam buka; letak sesi di luar jam buka kini ditolak.
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:00', '12:00'))
        ->assertUnprocessable()->assertJsonValidationErrors(['start_time'])->assertJsonMissingValidationErrors(['end_time'])
        ->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Senin, 10 November 2036 (08.00–10.00). Silakan pilih jam lain.');

    expect(AppointmentSession::query()->where('state', SessionState::Open)->count())->toBe(0);
});

it('PK-23, D-647: sesi manual di luar blok memakai lama jam buka cabang: 240 menit diterima, 241 ditolak pada end_time', function (string $end, bool $accepted) {
    ($this->openWeekly)('08:00', '12:00');

    $response = $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:00', $end));

    if ($accepted) {
        $response->assertRedirect();

        return;
    }
    $response->assertUnprocessable()->assertJsonValidationErrors(['end_time'])->assertJsonMissingValidationErrors(['start_time'])
        ->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 240 menit, sepanjang jam buka cabang pada Senin, 10 November 2036.');
    $this->assertDatabaseCount('appointment_sessions', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([['12:00', true], ['12:01', false]]);

it('PK-23, D-647, PK-58: letak sesi terhadap jam buka diperiksa aturan jam buka, bukan aturan lama sesi: sesi sepanjang jam buka di luar jam buka ditolak pada start_time', function () {
    ($this->openWeekly)('08:00', '12:00');

    // Dulu diterima di sini (letak sesi bukan urusan D-647); sejak PK-58 penolakannya dimiliki aturan jam buka (03-schedule-sessions/spec.md §Jam buka cabang dan horizon sesi).
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('18:00', '22:00'))
        ->assertUnprocessable()->assertJsonValidationErrors(['start_time'])->assertJsonMissingValidationErrors(['end_time'])
        ->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Senin, 10 November 2036 (08.00–12.00). Silakan pilih jam lain.');
    $this->assertDatabaseCount('appointment_sessions', 0);
});

it('PK-23, D-647: sesi yang sebagian di luar blok dinilai terhadap jam buka cabang, dua blok bersambungan tidak digabung', function () {
    ($this->openWeekly)('08:00', '09:00'); // 60 menit
    PracticeSchedule::factory()->create(($this->scheduleAttributes)(['start_time' => '08:00:00', 'end_time' => '10:00:00']));
    PracticeSchedule::factory()->create(($this->scheduleAttributes)(['start_time' => '10:00:00', 'end_time' => '12:00:00']));

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('09:00', '11:00'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 60 menit, sepanjang jam buka cabang pada Senin, 10 November 2036.');
});

it('PK-23, D-647: blok nonaktif, blok cabang lain, blok hari lain, dan blok dokter lain tidak membebaskan sesi dari batas jam buka', function (string $kind) {
    ($this->openWeekly)('08:00', '09:00');
    $otherBranch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    PracticeSchedule::factory()->create(($this->scheduleAttributes)(['start_time' => '08:00:00', 'end_time' => '12:00:00'] + match ($kind) {
        'nonaktif' => ['is_active' => false],
        'cabang lain' => ['branch_id' => $otherBranch->id],
        'hari lain' => ['day_of_week' => 2],
        'dokter lain' => ['doctor_id' => $otherDoctor->id],
    }));

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:00', '10:00'))
        ->assertUnprocessable()->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 60 menit, sepanjang jam buka cabang pada Senin, 10 November 2036.');
})->with(['nonaktif', 'cabang lain', 'hari lain', 'dokter lain']);

it('PK-23, D-647, PK-58: jam buka dibaca lewat pengecualian tanggal: buka lebih lama menerima, buka lebih singkat menolak lama sesi, tutup dan belum diatur ditolak aturan jam buka', function (string $state, ?string $rejectedOn, ?string $message) {
    if ($state === 'hari tidak buka') {
        BranchOpeningHour::factory()->create(['branch_id' => $this->branch->id, 'day_of_week' => 3, 'opens_at' => '08:00', 'closes_at' => '12:00']);
    } elseif ($state !== 'belum diatur') {
        ($this->openWeekly)('08:00', '12:00');
    }
    match ($state) {
        'buka lebih lama' => BranchOpeningException::factory()->open('08:00', '18:00')->create(['branch_id' => $this->branch->id, 'date' => '2036-11-10']),
        'tutup' => BranchOpeningException::factory()->create(['branch_id' => $this->branch->id, 'date' => '2036-11-10', 'is_closed' => true]),
        'buka lebih singkat' => BranchOpeningException::factory()->open('08:00', '10:00')->create(['branch_id' => $this->branch->id, 'date' => '2036-11-10']),
        default => null,
    };

    $response = $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:00', '17:00'));

    // Dulu tutup, hari tidak buka, dan belum diatur diterima di sini; sejak PK-58 ditolak aturan jam buka pada start_time (spec.md §Jam buka cabang dan horizon sesi, D-675, D-679).
    if ($rejectedOn === null) {
        $response->assertRedirect();

        return;
    }
    $response->assertUnprocessable()->assertJsonValidationErrors([$rejectedOn]);
    if ($message !== null) {
        $response->assertJsonPath("errors.{$rejectedOn}.0", $message);
    }
})->with([
    'buka lebih lama' => ['buka lebih lama', null, null],
    'tutup (pengecualian)' => ['tutup', 'start_time', 'Cabang tutup pada Senin, 10 November 2036. Silakan pilih tanggal lain.'],
    'hari tidak buka' => ['hari tidak buka', 'start_time', 'Cabang tutup pada Senin, 10 November 2036. Silakan pilih tanggal lain.'],
    'belum diatur' => ['belum diatur', 'start_time', 'Jam buka cabang ini belum diatur. Minta Admin mengisi jam buka cabang lebih dulu.'],
    'buka lebih singkat' => ['buka lebih singkat', 'end_time', null],
]);

it('PK-23, D-647: tiga zona cabang memakai tanggal dan jam lokal, termasuk saat tanggal UTC berbeda dari tanggal lokal', function (string $timezone, string $startUtc) {
    $branch = Branch::factory()->create(['timezone' => $timezone]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 1, 'opens_at' => '00:00', 'closes_at' => '03:00']);
    // PK-58: sesi pertama kini harus di dalam jam buka 00.00–03.00, jadi data memakai 00.00–03.00 (dulu 00.30–03.30); jam UTC yang diharapkan ikut bergeser 30 menit.
    $attributes = fn (string $end) => ($this->sessionAttributes)('00:00', $end, ['branch_id' => $branch->id]);

    $this->postJson(route('staff.sessions.store'), $attributes('03:00'))->assertRedirect();
    expect(AppointmentSession::query()->sole()->starts_at->toISOString())->toBe($startUtc);

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('04:30', '07:31', ['branch_id' => $branch->id]))
        ->assertUnprocessable()
        ->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 180 menit, sepanjang jam buka cabang pada Senin, 10 November 2036.');
})->with([
    'WIB' => ['Asia/Jakarta', '2036-11-09T17:00:00.000000Z'],
    'WITA' => ['Asia/Makassar', '2036-11-09T16:00:00.000000Z'],
    'WIT' => ['Asia/Jayapura', '2036-11-09T15:00:00.000000Z'],
]);

// ------------------------------------------------------------------ ubah sesi

it('PK-23, D-647: ubah jam atau tanggal sesi dinilai ulang, ubah kuota atau status saja pada sesi lama tidak', function () {
    ($this->openWeekly)('08:00', '10:00');
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 05:00:00', // 08.00–12.00 WIB, 240 menit
    ]);

    $this->patchJson(route('staff.sessions.update', $session), ['capacity' => 6])->assertRedirect();
    $this->patchJson(route('staff.sessions.update', $session), ['state' => SessionState::Closed->value])->assertRedirect();
    $this->patchJson(route('staff.sessions.update', $session), ['end_time' => '11:59'])
        ->assertUnprocessable()->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 120 menit, sepanjang jam buka cabang pada Senin, 10 November 2036.');
    $this->patchJson(route('staff.sessions.update', $session), ['date' => '2036-11-17'])
        ->assertUnprocessable()->assertJsonValidationErrors(['end_time']);

    $this->patchJson(route('staff.sessions.update', $session), ['end_time' => '10:00'])->assertRedirect();
    expect($session->refresh()->ends_at->toISOString())->toBe('2036-11-10T03:00:00.000000Z')
        ->and($session->capacity)->toBe(6)->and($session->state)->toBe(SessionState::Closed);
});

it('PK-23, D-647, PK-22: lama sesi dan bentrok muncul di isiannya masing-masing: end_time untuk lama, start_time untuk bentrok', function () {
    ($this->openWeekly)('08:00', '10:00');
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00', // 08.00–09.00 WIB
    ]);

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('09:00', '11:30'))
        ->assertUnprocessable()->assertJsonValidationErrors(['end_time'])->assertJsonMissingValidationErrors(['start_time']);
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:30', '09:30'))
        ->assertUnprocessable()->assertJsonValidationErrors(['start_time'])->assertJsonMissingValidationErrors(['end_time']);
});

it('PK-23, D-647: pesan lama sesi tidak menyebut nama cabang lain dan satu galat tidak menulis audit', function () {
    ($this->openWeekly)('08:00', '09:00');
    $named = Branch::factory()->create(['name' => 'Cabang Rahasia Seberang']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $named->id]);

    $response = $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('08:00', '10:00'))->assertUnprocessable();

    expect($response->getContent())->not->toContain('Rahasia')->and(Activity::query()->count())->toBe(0);
});
