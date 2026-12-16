<?php

use App\Actions\Schedules\SavePracticeSchedule;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\BranchSessionQuota;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

// PK-58 (domains/03-schedule-sessions/spec.md §Jam buka cabang dan horizon sesi; D-503, D-515, D-674..D-680): setiap jadwal mingguan,
// baris onboarding, sesi manual, dan sesi yang digeser atau dibuka kembali berada di dalam jam buka cabangnya pada tanggal lokal sesi.
// Cabang Padang buka Senin–Jumat 08.00–16.00 dan tutup Sabtu–Minggu. Hari ini Senin 21 Desember 2026 pukul 00.30 WIB.

const OUTSIDE_WEEKLY = 'Jam praktik berada di luar jam buka cabang pada hari Senin (08.00–16.00). Silakan pilih jam lain.';
const NOT_CONFIGURED = 'Jam buka cabang ini belum diatur. Minta Admin mengisi jam buka cabang lebih dulu.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 17:30:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]);
    $this->padang = Branch::factory()->create(['name' => 'Cabang Padang', 'address' => 'Jalan Tetap 1', 'timezone' => 'Asia/Jakarta']);
    $this->bukittinggi = Branch::factory()->create(['name' => 'Cabang Bukittinggi', 'address' => 'Jalan Tetap 2', 'timezone' => 'Asia/Jakarta']);
    foreach ([$this->padang, $this->bukittinggi] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    }
    foreach ([1, 2, 3, 4, 5] as $day) {
        BranchOpeningHour::factory()->create(['branch_id' => $this->padang->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
    }
    // Bukittinggi punya pengecualian tanggal tetapi tidak punya baris mingguan: "belum diatur".
    BranchOpeningException::factory()->open('08:00', '12:00')->create(['branch_id' => $this->bukittinggi->id, 'date' => '2026-12-28']);

    $this->scheduleAttributes = fn (array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '13:00', 'end_time' => '16:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes);
    $this->sessionAttributes = fn (string $date, string $start, string $end, array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id,
        'date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ], $changes);
    $this->actingAs($this->owner);
});

// ------------------------------------------------------------------ jadwal mingguan

it('PK-58, D-503, D-515: jadwal mingguan di dalam jam buka hari itu diterima, tepat buka dan tepat tutup boleh', function (string $start, string $end, int $duration) {
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => $duration]))
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(PracticeSchedule::query()->sole()->branch_id)->toBe($this->padang->id);
})->with([
    'tepat sampai tutup' => ['13:00', '16:00', 60],
    'tepat buka sampai tutup' => ['08:00', '16:00', 60],
    'tepat dari buka' => ['08:00', '09:00', 30],
]);

it('PK-58, D-503, D-515, D-674: jadwal mingguan di luar jam buka ditolak pada start_time tanpa baris dan tanpa audit', function (int $day, string $start, string $end, string $message) {
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end]))
        ->assertUnprocessable()->assertJsonValidationErrors(['start_time'])->assertJsonPath('errors.start_time.0', $message);

    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'selesai lewat tutup' => [1, '14:00', '17:00', OUTSIDE_WEEKLY],
    'mulai sebelum buka' => [1, '07:00', '10:00', OUTSIDE_WEEKLY],
    'satu menit lewat tutup' => [1, '15:00', '16:01', OUTSIDE_WEEKLY],
    'hari tanpa baris jam buka (Sabtu)' => [6, '09:00', '12:00', 'Cabang tutup pada hari Sabtu. Silakan pilih hari lain.'],
    'hari tanpa baris jam buka (Minggu)' => [7, '09:00', '12:00', 'Cabang tutup pada hari Minggu. Silakan pilih hari lain.'],
]);

it('PK-58, D-515, D-674: cabang tanpa baris jam buka mingguan "belum diatur" menolak jadwal, walau punya pengecualian tanggal', function () {
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['branch_id' => $this->bukittinggi->id, 'start_time' => '08:00', 'end_time' => '09:00']))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', NOT_CONFIGURED);

    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('PK-58, D-674: jadwal mingguan dibandingkan dengan jam buka mingguan hari itu saja, pengecualian tutup satu tanggal tidak menolaknya', function () {
    BranchOpeningException::factory()->create(['branch_id' => $this->padang->id, 'date' => '2026-12-28']); // Senin 28 Desember tutup
    BranchOpeningException::factory()->open('06:00', '20:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-21']);

    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '08:00', 'end_time' => '12:00']))->assertRedirect();
    // Jam buka lebih lama pada satu tanggal tidak membuat jam di luar jam buka mingguan sah.
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '07:00', 'end_time' => '09:00']))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', OUTSIDE_WEEKLY);

    $this->assertDatabaseCount('practice_schedules', 1);
});

it('PK-58, D-674: ubah jadwal lama yang di luar jam buka: kuota saja dan nonaktifkan diterima, ubah jam, hari, atau aktifkan kembali ditolak', function (bool $isActive, array $changes, ?string $message) {
    // Jadwal lama dibuat langsung lewat factory sebelum aturan ini (Senin 07.00–10.00, jam buka mulai 08.00).
    $schedule = PracticeSchedule::factory()->create(($this->scheduleAttributes)(['start_time' => '07:00:00', 'end_time' => '10:00:00', 'is_active' => $isActive]));
    $before = $schedule->refresh()->getRawOriginal();

    $response = $this->patchJson(route('staff.schedules.update', $schedule), $changes);

    if ($message === null) {
        $response->assertRedirect()->assertSessionHasNoErrors();

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors.start_time.0', $message);
    expect($schedule->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'ubah kuota saja' => [true, ['default_capacity' => 7], null],
    'nonaktifkan' => [true, ['is_active' => false], null],
    'aktifkan kembali jadwal nonaktif di luar jam buka' => [false, ['is_active' => true], OUTSIDE_WEEKLY],
    'jam mulai berubah' => [true, ['start_time' => '07:30'], OUTSIDE_WEEKLY],
    'lama sesi berubah' => [true, ['session_duration_minutes' => 60], OUTSIDE_WEEKLY],
    'hari berubah ke Sabtu' => [true, ['day_of_week' => 6], 'Cabang tutup pada hari Sabtu. Silakan pilih hari lain.'],
    'jam dipindah ke dalam jam buka' => [true, ['start_time' => '08:00', 'end_time' => '10:00'], null],
]);

it('PK-58, D-503: pemeriksaan ada di Action: SavePracticeSchedule menolak jadwal di luar jam buka dengan galat start_time dan tanpa baris', function () {
    $save = fn () => app(SavePracticeSchedule::class)->handle(null, ($this->scheduleAttributes)(['start_time' => '14:00', 'end_time' => '17:00']), $this->owner);

    expect($save)->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toBe(['start_time' => [OUTSIDE_WEEKLY]]);
    });
    $this->assertDatabaseCount('practice_schedules', 0);
});

it('PK-58, D-642: galat lama sesi (session_duration_minutes) dinilai sebelum jam buka dan galat jam buka sebelum bentrok', function () {
    // Durasi 181 menit pada blok 14.00–17.00 (di luar jam buka) → galat durasi saja; bentrok tidak dibaca.
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '14:00', 'end_time' => '17:00', 'session_duration_minutes' => 181]))
        ->assertUnprocessable()->assertJsonValidationErrors(['session_duration_minutes'])->assertJsonMissingValidationErrors(['start_time']);

    // Jadwal 14.00–17.00 bentrok dengan sesi dokter yang sama, tetapi yang muncul pesan jam buka, bukan bentrok.
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'starts_at' => '2026-12-21 07:00:00', 'ends_at' => '2026-12-21 08:00:00',
    ]);
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '14:00', 'end_time' => '17:00']))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', OUTSIDE_WEEKLY);
});

// ------------------------------------------------------------------ onboarding

describe('onboarding', function () {
    beforeEach(function () {
        $this->assistant = User::factory()->withCurrentConsent()->create();
        $this->onboardingDoctor = Doctor::factory()->create(['late_after_minutes' => null]);
        DoctorBranch::factory()->create(['doctor_id' => $this->onboardingDoctor->id, 'branch_id' => $this->padang->id]);
        $this->assignment = DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $this->onboardingDoctor->id, 'branch_id' => $this->padang->id, 'assistant_user_id' => $this->assistant->id,
        ]);
        $this->row = fn (array $changes = []) => array_replace([
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 30, 'default_capacity' => 7,
        ], $changes);
        $this->complete = fn (array $rows) => $this->actingAs($this->assistant)->postJson(route('staff.onboarding.complete', $this->assignment), [
            'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true, 'practice_schedules' => $rows,
        ]);
    });

    it('PK-58, D-503: onboarding dengan satu baris di luar jam buka gagal pada baris itu dan tidak menyimpan apa pun', function () {
        $response = ($this->complete)([($this->row)(), ($this->row)(['day_of_week' => 2, 'start_time' => '15:00', 'end_time' => '17:00']), ($this->row)(['day_of_week' => 6])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['practice_schedules.1.start_time', 'practice_schedules.2.start_time'])
            ->assertJsonMissingValidationErrors(['practice_schedules.0.start_time']);
        expect($response->json('errors'))->toMatchArray([
            'practice_schedules.1.start_time' => ['Jam praktik berada di luar jam buka cabang pada hari Selasa (08.00–16.00). Silakan pilih jam lain.'],
            'practice_schedules.2.start_time' => ['Cabang tutup pada hari Sabtu. Silakan pilih hari lain.'],
        ]);

        $this->assertDatabaseCount('practice_schedules', 0);
        $this->assertDatabaseCount('activity_log', 0);
        expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)->and($this->onboardingDoctor->refresh()->late_after_minutes)->toBeNull();
    });

    it('PK-58, D-503: onboarding pada cabang "belum diatur" menolak baris jadwal dengan pesan belum diatur', function () {
        DoctorBranch::factory()->create(['doctor_id' => $this->onboardingDoctor->id, 'branch_id' => $this->bukittinggi->id]);
        $this->assignment->update(['branch_id' => $this->bukittinggi->id]);

        $response = ($this->complete)([($this->row)()])->assertUnprocessable();
        expect($response->json('errors'))->toMatchArray(['practice_schedules.0.start_time' => [NOT_CONFIGURED]]);
        $this->assertDatabaseCount('practice_schedules', 0);
    });

    it('PK-58, D-503: onboarding dengan semua baris di dalam jam buka tersimpan, jadwal lama di luar jam buka yang tak berubah tidak diperiksa', function () {
        $legacy = PracticeSchedule::factory()->create([
            'doctor_id' => $this->onboardingDoctor->id, 'branch_id' => $this->padang->id, 'day_of_week' => 3, 'start_time' => '07:00:00', 'end_time' => '09:00:00',
        ]);

        ($this->complete)([($this->row)(['start_time' => '14:00', 'end_time' => '16:00']), ($this->row)(['id' => $legacy->id, 'day_of_week' => 3, 'start_time' => '07:00', 'end_time' => '09:00', 'default_capacity' => 8])])
            ->assertSessionHasNoErrors();

        expect(PracticeSchedule::query()->count())->toBe(2)->and($this->assignment->refresh()->status)->toBe(AssignmentStatus::Active);
    });
});

// ------------------------------------------------------------------ sesi manual

it('PK-58, D-503, D-515: sesi manual di dalam jam buka diterima, termasuk tepat dari buka sampai tutup', function (string $start, string $end) {
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', $start, $end))->assertRedirect()->assertSessionHasNoErrors();

    expect(AppointmentSession::query()->sole()->capacity)->toBe(5);
})->with([['09:00', '10:00'], ['08:00', '16:00'], ['15:00', '16:00']]);

it('PK-58, D-503, D-515, D-675, D-679: sesi manual di luar jam buka, hari tutup, dan pengecualian tutup ditolak pada start_time', function (string $date, string $start, string $end, string $message) {
    BranchOpeningException::factory()->create(['branch_id' => $this->padang->id, 'date' => '2026-12-24']); // Kamis 24 Desember tutup

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)($date, $start, $end))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', $message)->assertJsonMissingValidationErrors(['date', 'end_time']);

    $this->assertDatabaseCount('appointment_sessions', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'selesai lewat tutup' => ['2026-12-28', '15:00', '17:00', 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.'],
    'mulai sebelum buka' => ['2026-12-28', '07:00', '08:00', 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.'],
    'hari tanpa baris jam buka (Sabtu)' => ['2026-12-26', '09:00', '10:00', 'Cabang tutup pada Sabtu, 26 Desember 2026. Silakan pilih tanggal lain.'],
    'pengecualian tutup' => ['2026-12-24', '09:00', '10:00', 'Cabang tutup pada Kamis, 24 Desember 2026. Silakan pilih tanggal lain.'],
]);

it('PK-58, D-503: pengecualian buka lebih lama menambah jam yang sah pada tanggal itu, dan pengecualian buka lebih singkat menyempitkannya', function () {
    BranchOpeningException::factory()->open('08:00', '20:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-25']); // Jumat 25 Desember
    BranchOpeningException::factory()->open('08:00', '12:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-23']); // Rabu 23 Desember

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-25', '16:00', '19:00'))->assertRedirect();
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-23', '11:00', '13:00'))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Rabu, 23 Desember 2026 (08.00–12.00). Silakan pilih jam lain.');

    expect(AppointmentSession::query()->count())->toBe(1);
});

it('PK-58, D-515, D-679: sesi manual pada cabang "belum diatur" ditolak walau tanggalnya punya pengecualian buka', function () {
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '09:00', '10:00', ['branch_id' => $this->bukittinggi->id]))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', NOT_CONFIGURED);

    $this->assertDatabaseCount('appointment_sessions', 0);
});

it('PK-58, D-676: sesi yang melewati tengah malam tidak pernah di dalam jam buka: ditolak, tanpa baris', function () {
    // Jam buka satu tanggal tidak melewati tengah malam (02 spec-aturan-operasional.md §4.14), jadi sesi 23.30–00.30 tidak mungkin sah.
    BranchOpeningHour::query()->where('branch_id', $this->padang->id)->where('day_of_week', 1)->update(['opens_at' => '00:00', 'closes_at' => '23:59']);

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '23:30', '00:30'))->assertUnprocessable();

    $this->assertDatabaseCount('appointment_sessions', 0);
});

it('PK-58, D-678: tanggal sesi manual paling lambat sama dengan batas pemesanan 12 bulan: tepat di batas diterima, sehari lewat ditolak pada date', function () {
    // Hari ini Senin 21 Desember 2026; batas pemesanan menurut AppointmentSession::bookingHorizonEndsAt() = Selasa 21 Desember 2027.
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2027-12-21', '09:00', '10:00'))->assertRedirect()->assertSessionHasNoErrors();

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2027-12-22', '09:00', '10:00'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date'])->assertJsonPath('errors.date.0', 'Tanggal sesi paling lambat Selasa, 21 Desember 2027.')
        ->assertJsonMissingValidationErrors(['start_time', 'end_time']);

    expect(AppointmentSession::query()->count())->toBe(1);
});

it('PK-58, D-677: urutan pesan sesi: horizon lebih dulu, lalu lama sesi, lalu jam buka, lalu bentrok', function () {
    // Lewat horizon dan di luar jam buka: hanya galat date.
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2027-12-25', '17:00', '18:00'))
        ->assertUnprocessable()->assertJsonValidationErrors(['date'])->assertJsonMissingValidationErrors(['start_time', 'end_time']);

    // Terlalu lama sekaligus di luar jam buka: hanya pesan lama sesi D-647 pada end_time (jam buka Senin = 480 menit).
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '06:00', '17:30'))
        ->assertUnprocessable()->assertJsonValidationErrors(['end_time'])->assertJsonMissingValidationErrors(['start_time', 'date'])
        ->assertJsonPath('errors.end_time.0', 'Lama sesi maksimal 480 menit, sepanjang jam buka cabang pada Senin, 28 Desember 2026.');

    // Di luar jam buka sekaligus bentrok dengan sesi dokter itu: yang muncul pesan jam buka.
    AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'starts_at' => '2026-12-28 09:00:00', 'ends_at' => '2026-12-28 10:00:00']); // 16.00–17.00 WIB
    AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 03:00:00']); // 09.00–10.00 WIB
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '16:00', '17:00'))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.');
    // Di dalam jam buka tetapi bentrok: pesan bentrok yang ada.
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '09:30', '10:30'))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.');
});

it('PK-58, D-503: pesan jam buka hanya menyebut cabang sesi itu sendiri', function () {
    $response = $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '17:00', '18:00'))->assertUnprocessable();

    expect($response->getContent())->not->toContain('Bukittinggi')->not->toContain('Padang');
});

// ------------------------------------------------------------------ geser, ubah kuota, tutup, batal, buka kembali

describe('sesi tersimpan', function () {
    beforeEach(function () {
        // Sesi lama di luar jam buka: Senin 28 Desember 2026 15.00–17.00 WIB (jam buka tutup 16.00), dibuat lewat factory sebelum aturan ini.
        $this->outside = fn (array $changes = []) => AppointmentSession::factory()->create(array_replace([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'capacity' => 5,
            'starts_at' => '2026-12-28 08:00:00', 'ends_at' => '2026-12-28 10:00:00',
        ], $changes));
        $this->inside = fn (array $changes = []) => AppointmentSession::factory()->create(array_replace([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'capacity' => 5,
            'starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 03:00:00', // 09.00–10.00 WIB
        ], $changes));
    });

    it('PK-58, D-675: geser jam atau tanggal sesi ke luar jam buka ditolak pada start_time dan sesi tidak berubah', function (array $changes, string $message) {
        $session = ($this->inside)();
        $before = $session->refresh()->getRawOriginal();

        $this->patchJson(route('staff.sessions.update', $session), $changes)->assertUnprocessable()->assertJsonPath('errors.start_time.0', $message);

        expect($session->refresh()->getRawOriginal())->toBe($before);
        $this->assertDatabaseCount('activity_log', 0);
    })->with([
        'jam selesai lewat tutup' => [['start_time' => '15:00', 'end_time' => '17:00'], 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.'],
        'jam mulai sebelum buka' => [['start_time' => '07:00', 'end_time' => '09:00'], 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.'],
        'tanggal dipindah ke Sabtu' => [['date' => '2027-01-02'], 'Cabang tutup pada Sabtu, 2 Januari 2027. Silakan pilih tanggal lain.'],
    ]);

    it('PK-58, D-675: geser ke dalam jam buka diterima', function () {
        $session = ($this->outside)();

        $this->patchJson(route('staff.sessions.update', $session), ['start_time' => '09:00', 'end_time' => '10:00'])->assertRedirect()->assertSessionHasNoErrors();

        expect($session->refresh()->starts_at->toISOString())->toBe('2026-12-28T02:00:00.000000Z');
    });

    it('PK-58, D-675: sesi lama di luar jam buka tetap bisa diubah kuotanya, ditutup, dan dibatalkan', function (array $changes) {
        $session = ($this->outside)();

        $this->patchJson(route('staff.sessions.update', $session), $changes)->assertRedirect()->assertSessionHasNoErrors();

        expect($session->refresh()->starts_at->toISOString())->toBe('2026-12-28T08:00:00.000000Z');
    })->with([
        'ubah kuota' => [['capacity' => 6]],
        'tutup' => [['state' => 'closed']],
        'batalkan' => [['state' => 'cancelled']],
    ]);

    it('PK-58, D-675: sesi yang dibatalkan sambil jam atau tanggalnya digeser ke luar jam buka tidak diperiksa jam buka', function () {
        $session = ($this->inside)();

        $this->patchJson(route('staff.sessions.update', $session), ['state' => 'cancelled', 'start_time' => '15:00', 'end_time' => '17:00'])
            ->assertRedirect()->assertSessionHasNoErrors();

        expect($session->refresh()->state)->toBe(SessionState::Cancelled);
    });

    it('PK-58, D-675: buka kembali sesi Dibatalkan atau Ditutup yang kini di luar jam buka ditolak, yang di dalam jam buka diterima', function (SessionState $from, bool $isInside, bool $accepted) {
        $session = $isInside ? ($this->inside)(['state' => $from]) : ($this->outside)(['state' => $from]);

        $response = $this->patchJson(route('staff.sessions.update', $session), ['state' => 'open']);

        if ($accepted) {
            $response->assertRedirect()->assertSessionHasNoErrors();
            expect($session->refresh()->state)->toBe(SessionState::Open);

            return;
        }
        $response->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.');
        expect($session->refresh()->state)->toBe($from);
        $this->assertDatabaseCount('activity_log', 0);
    })->with([
        'Dibatalkan di luar jam buka' => [SessionState::Cancelled, false, false],
        'Ditutup di luar jam buka' => [SessionState::Closed, false, false],
        'Dibatalkan di dalam jam buka' => [SessionState::Cancelled, true, true],
        'Ditutup di dalam jam buka' => [SessionState::Closed, true, true],
    ]);
});

// ------------------------------------------------------------------ tiga zona

it('PK-58, D-503, D-98: perbandingan memakai jam lokal cabang di tiga zona: 08.00 lokal diterima dan 07.00 lokal ditolak', function (string $timezone, string $startUtc) {
    $branch = Branch::factory()->create(['name' => 'Cabang '.$timezone, 'timezone' => $timezone]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '07:00', '08:00', ['branch_id' => $branch->id]))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi berada di luar jam buka cabang pada Senin, 28 Desember 2026 (08.00–16.00). Silakan pilih jam lain.');
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '08:00', '09:00', ['branch_id' => $branch->id]))->assertRedirect();

    expect(AppointmentSession::query()->sole()->starts_at->toISOString())->toBe($startUtc);
})->with([
    'WIB' => ['Asia/Jakarta', '2026-12-28T01:00:00.000000Z'],
    'WITA' => ['Asia/Makassar', '2026-12-28T00:00:00.000000Z'],
    'WIT' => ['Asia/Jayapura', '2026-12-27T23:00:00.000000Z'],
]);

it('PK-58, D-503, D-98: jadwal mingguan di tiga zona dibandingkan dengan jam buka lokal yang sama', function (string $timezone) {
    $branch = Branch::factory()->create(['name' => 'Cabang '.$timezone, 'timezone' => $timezone]);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => 1, 'opens_at' => '08:00', 'closes_at' => '16:00']);

    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['branch_id' => $branch->id, 'start_time' => '07:00', 'end_time' => '08:00']))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', OUTSIDE_WEEKLY);
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['branch_id' => $branch->id, 'start_time' => '08:00', 'end_time' => '09:00']))->assertRedirect();
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']);

// ------------------------------------------------------------------ pembanding bentrok

it('PK-58, D-642: slot yang tidak akan terbit karena jam buka tidak menghalangi sesi manual dokter itu di cabang lain', function () {
    // Jadwal Selasa 07.00–10.00 di Padang: slot 07.00–08.00 tidak akan terbit (jam buka 08.00). Dibuat lewat factory (sebelum aturan ini).
    PracticeSchedule::factory()->create(($this->scheduleAttributes)(['day_of_week' => 2, 'start_time' => '07:00:00', 'end_time' => '10:00:00']));
    BranchOpeningHour::factory()->create(['branch_id' => $this->bukittinggi->id, 'day_of_week' => 2, 'opens_at' => '06:00', 'closes_at' => '16:00']);

    // Selasa 22 Desember 2026: 07.00–08.00 di cabang lain diterima, 08.00–09.00 masih bentrok dengan slot yang benar-benar akan terbit.
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-22', '07:00', '08:00', ['branch_id' => $this->bukittinggi->id]))
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-22', '08:00', '09:00', ['branch_id' => $this->bukittinggi->id]))
        ->assertUnprocessable()->assertJsonPath('errors.start_time.0', 'Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.');
});

// ------------------------------------------------------------------ otorisasi lebih dulu

it('PK-58, D-90: pengguna tanpa hak mendapat 404 atau 403 yang sama seperti sebelumnya, bukan pesan jam buka', function () {
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();

    $this->actingAs($outsider)->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['branch_id' => $this->bukittinggi->id]))->assertNotFound();
    $this->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '14:00', 'end_time' => '17:00']))->assertNotFound();
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '17:00', '18:00'))->assertNotFound();
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-26', '09:00', '10:00', ['branch_id' => $this->bukittinggi->id]))->assertNotFound();

    $patient = User::factory()->withCurrentConsent()->create();
    $this->actingAs($patient)->postJson(route('staff.schedules.store'), ($this->scheduleAttributes)(['start_time' => '14:00', 'end_time' => '17:00']))->assertForbidden();
    $this->postJson(route('staff.sessions.store'), ($this->sessionAttributes)('2026-12-28', '17:00', '18:00'))->assertForbidden();

    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('appointment_sessions', 0);
    expect(Activity::query()->count())->toBe(0);
});
