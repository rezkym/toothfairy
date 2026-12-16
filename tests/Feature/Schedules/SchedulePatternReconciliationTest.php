<?php

use App\Actions\Schedules\GenerateSessions;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-26, SCHED-12, D-507, D-514, D-529, D-530 (domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan): menyimpan jadwal atau
 * pengecualian dokter membatalkan sesi kosong mendatang yang tidak sesuai, menandai sesi berpasien, dan menerbitkan sesi langsung.
 *
 * Sekarang Senin 21 Desember 2026 pukul 10.00 WIB, horizon satu bulan (sampai 21 Januari 2027): Senin berikutnya 28 Des, 4, 11, dan 18 Jan.
 * Cabang Padang buka Senin-Sabtu 07.00-21.00. drg. Sari praktik Senin 08.00-11.00, sesi 60 menit, kuota awal 5.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 03:00:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 1]);
    Notification::fake();
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji']);
    $this->sari = $this->owner->doctor()->sole();
    $this->sari->update(['display_name' => 'drg. Sari Uji', 'late_after_minutes' => 15]);
    $this->makeBranch = function (string $name): Branch {
        $branch = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => $name, 'address' => 'Jalan Tetap 1', 'timezone' => 'Asia/Jakarta']);
        $branch->openingHours()->where('day_of_week', 7)->delete();
        DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $branch->id]);

        return $branch;
    };
    $this->padang = ($this->makeBranch)('Padang Uji');
    $this->makeSchedule = fn (array $changes = []): PracticeSchedule => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes));
    $this->session = fn (string $date, string $start, string $end, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id,
        'starts_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$start}", 'Asia/Jakarta')),
        'ends_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$end}", 'Asia/Jakarta')),
    ], $changes));
    /** Sesi yang jamnya mulai pada tanggal dan jam lokal itu. */
    $this->at = fn (string $date, string $start): AppointmentSession => AppointmentSession::query()
        ->where('starts_at', ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$start}", 'Asia/Jakarta')))->orderBy('id')->firstOrFail();
    $this->book = fn (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->create(['name' => 'Budi Uji']))->create(['appointment_session_id' => $session->id, 'status' => $status]);
    /** @return list<string> "08:00-09:00 keadaan alasan versi" semua sesi drg. Sari pada tanggal lokal itu, urut jam mulai lalu id */
    $this->day = fn (string $date): array => AppointmentSession::query()->where('doctor_id', $this->sari->id)->orderBy('starts_at')->orderBy('id')->get()
        ->filter(fn (AppointmentSession $session): bool => $session->starts_at->setTimezone('Asia/Jakarta')->toDateString() === $date)
        ->map(fn (AppointmentSession $session): string => implode(' ', [
            $session->starts_at->setTimezone('Asia/Jakarta')->format('H:i').'-'.$session->ends_at->setTimezone('Asia/Jakarta')->format('H:i'),
            $session->state->value, $session->getRawOriginal('attention_reason') ?? '-', 'v'.$session->queue_version,
        ]))->values()->all();
    $this->patchSchedule = fn (PracticeSchedule $schedule, array $changes) => $this->actingAs($this->owner)
        ->patchJson(route('staff.schedules.update', $schedule), $changes);
    $this->cancelAudits = fn () => Activity::query()->where('description', 'auto_cancel_session')->orderBy('subject_id')->get();
});

// ------------------------------------------------------------------ pola berubah

it('PK-26, D-507: pola diperpanjang mempertahankan sesi yang slotnya masih ada dan langsung menerbitkan slot barunya', function () {
    $schedule = ($this->makeSchedule)();
    expect(app(GenerateSessions::class)->handle())->toBe(12);

    ($this->patchSchedule)($schedule, ['end_time' => '12:00'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 open - v0', '09:00-10:00 open - v0', '10:00-11:00 open - v0', '11:00-12:00 open - v0'])
        ->and(($this->day)('2026-12-21'))->toBe(['11:00-12:00 open - v0'])
        ->and(($this->day)('2027-01-18'))->toHaveCount(4)
        ->and(AppointmentSession::query()->count())->toBe(17)
        ->and(AppointmentSession::query()->where('state', SessionState::Cancelled)->count())->toBe(0)
        ->and(($this->cancelAudits)())->toHaveCount(0)
        ->and(app(GenerateSessions::class)->handle())->toBe(0);
});

it('PK-26, D-507, D-514: lama sesi berubah membatalkan sesi kosong, menandai sesi berpasien, dan melewati slot yang beririsan dengannya', function () {
    $schedule = ($this->makeSchedule)();
    app(GenerateSessions::class)->handle();
    $appointment = ($this->book)(($this->at)('2026-12-28', '09:00'));

    ($this->patchSchedule)($schedule, ['session_duration_minutes' => 90])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 open pattern_changed v0', '10:00-11:00 cancelled - v1'])
        ->and(($this->day)('2027-01-04'))->toBe([
            '08:00-09:00 cancelled - v1', '08:00-09:30 open - v0', '09:00-10:00 cancelled - v1', '09:30-11:00 open - v0', '10:00-11:00 cancelled - v1',
        ])
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(($this->cancelAudits)())->toHaveCount(11);
    Notification::assertNothingSent();
});

it('PK-26, D-530, BR-06: satu catatan aktivitas per sesi yang dibatalkan, dengan pelaku, sesi, alasan, serta keadaan sebelum dan sesudah', function () {
    $schedule = ($this->makeSchedule)();
    $session = ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id, 'capacity' => 5]);

    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();

    $snapshot = [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'practice_schedule_id' => $schedule->id,
        'starts_at' => '2026-12-28T01:00:00.000000Z', 'ends_at' => '2026-12-28T02:00:00.000000Z', 'capacity' => 5, 'state' => 'open',
    ];
    $activity = ($this->cancelAudits)()->sole();
    expect($activity->log_name)->toBe('schedules')
        ->and($activity->causer->is($this->owner))->toBeTrue()
        ->and($activity->subject->is($session))->toBeTrue()
        ->and($activity->properties->toArray())->toEqual([
            'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'reason' => 'pattern_changed',
            'before' => $snapshot, 'after' => ['state' => 'cancelled'] + $snapshot,
        ]);
    $this->assertDatabaseHas('activity_log_branches', ['activity_log_id' => $activity->id, 'branch_id' => $this->padang->id]);
});

it('PK-26, D-639: sesi yang hanya berisi pasien Tidak Hadir dianggap kosong dan status pendaftarannya tidak berubah', function () {
    $schedule = ($this->makeSchedule)();
    $session = ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    $appointment = ($this->book)($session, AppointmentStatus::NoShow);

    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1'])
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::NoShow);
});

it('PK-26, D-639: pendaftaran yang memakai kuota membuat sesi berpasien: ditandai, tidak dibatalkan', function (AppointmentStatus $status) {
    $schedule = ($this->makeSchedule)();
    $appointment = ($this->book)(($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]), $status);

    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 open pattern_changed v0'])
        ->and($appointment->refresh()->status)->toBe($status);
})->with([AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Waiting]);

it('PK-26: sesi yang sedang berjalan, sudah lewat, atau sudah Dibatalkan tidak disentuh', function () {
    $schedule = ($this->makeSchedule)();
    ($this->session)('2026-12-21', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    ($this->session)('2026-12-21', '09:30', '10:30', ['practice_schedule_id' => $schedule->id]);
    ($this->session)('2026-12-21', '10:00', '11:00', ['practice_schedule_id' => $schedule->id]);
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id, 'state' => SessionState::Cancelled, 'queue_version' => 4]);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();

    expect(AppointmentSession::query()->orderBy('id')->limit(4)->get()->map->getRawOriginal()->all())->toBe($before)
        ->and(($this->cancelAudits)())->toHaveCount(0);
});

it('PK-26: sesi yang digeser petugas dinilai dari slot terbitnya, bukan dari jam sekarang', function () {
    $schedule = ($this->makeSchedule)();
    $issued = fn (string $start, string $end): array => ['issued_starts_at' => "2026-12-28 {$start}", 'issued_ends_at' => "2026-12-28 {$end}", 'practice_schedule_id' => $schedule->id];
    // Slot asal 08.00-09.00 masih ada di pola baru walau jamnya kini 15.00; slot asal 10.00-11.00 hilang walau jamnya kini 08.00.
    ($this->session)('2026-12-28', '15:00', '16:00', $issued('01:00:00', '02:00:00'));
    ($this->session)('2026-12-28', '08:00', '09:00', $issued('03:00:00', '04:00:00'));

    ($this->patchSchedule)($schedule, ['end_time' => '10:00'])->assertRedirect()->assertSessionHasNoErrors();

    // Slot 08.00 sudah pernah terbit (sesi yang kini 15.00) jadi tidak terbit lagi; slot 09.00 belum pernah.
    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 open - v0', '15:00-16:00 open - v0']);
});

it('PK-26: tanggal pengecualian dokter tidak ikut menentukan "slot masih ada", sehingga sesi berpasien di tanggal itu tidak ditandai ulang', function () {
    $schedule = ($this->makeSchedule)();
    ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    ($this->book)(($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]));

    ($this->patchSchedule)($schedule, ['end_time' => '12:00'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 open - v0']);
});

it('PK-26: mengubah kuota awal atau menyimpan tanpa perubahan tidak membatalkan, menandai, atau menerbitkan apa pun', function (array $changes) {
    $schedule = ($this->makeSchedule)();
    ($this->book)(($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id, 'capacity' => 5]));
    // Sesi lama dari pola lain: tidak sesuai, tetapi simpanan ini tidak mengubah pola.
    ($this->session)('2026-12-29', '08:00', '09:00', ['practice_schedule_id' => $schedule->id, 'capacity' => 5]);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();

    ($this->patchSchedule)($schedule, $changes)->assertRedirect()->assertSessionHasNoErrors();

    expect(AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before)
        ->and(($this->cancelAudits)())->toHaveCount(0);
})->with(['kuota awal 5 ke 8' => [['default_capacity' => 8]], 'nilai sama' => [['start_time' => '08:00', 'default_capacity' => 5]]]);

it('PK-26, D-670: mengembalikan pola tidak membuka kembali sesi yang dibatalkan, dan penanda sesi berpasien yang slotnya kembali ke pola dikosongkan', function () {
    $schedule = ($this->makeSchedule)();
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)(($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]));
    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();
    expect(($this->day)('2026-12-28'))->toContain('09:00-10:00 open pattern_changed v0');

    ($this->patchSchedule)($schedule, ['day_of_week' => 1])->assertRedirect()->assertSessionHasNoErrors();

    // Hanya slot 10.00 yang belum pernah terbit. Pengosongan penanda tidak menaikkan queue_version (tetap v0) dan tidak diaudit.
    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 open - v0', '10:00-11:00 open - v0'])
        ->and(Activity::query()->where('subject_type', (new AppointmentSession)->getMorphClass())->where('description', '!=', 'auto_cancel_session')->count())->toBe(0)
        ->and(($this->day)('2026-12-29'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 cancelled - v1', '10:00-11:00 cancelled - v1']);
});

it('PK-26, D-670, D-672: pola dikembalikan lalu diubah lagi memunculkan baris kembali', function () {
    $schedule = ($this->makeSchedule)();
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();
    ($this->patchSchedule)($schedule, ['day_of_week' => 1])->assertRedirect();
    expect($session->refresh()->getRawOriginal('attention_reason'))->toBeNull();

    ($this->patchSchedule)($schedule, ['day_of_week' => 3])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('pattern_changed');
});

it('PK-26, D-672: penanda tunggal dinilai ulang; sesi yang masih di luar jam buka tidak keluar dari kartu walau polanya dikembalikan', function () {
    $schedule = ($this->makeSchedule)();
    $this->padang->openingHours()->where('day_of_week', 1)->update(['opens_at' => '07:00', 'closes_at' => '16:00']);
    // Slot asal 09.00 (di dalam jam buka dan pola), tetapi petugas sudah menggesernya ke 17.00; jam buka Senin kemudian diperpendek ke 16.00.
    $session = ($this->session)('2026-12-28', '17:00', '18:00', [
        'practice_schedule_id' => $schedule->id, 'issued_starts_at' => '2026-12-28 02:00:00', 'issued_ends_at' => '2026-12-28 03:00:00',
        'attention_reason' => 'outside_opening_hours',
    ]);
    ($this->book)($session);
    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();
    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('pattern_changed');

    ($this->patchSchedule)($schedule, ['day_of_week' => 1])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('outside_opening_hours')
        ->and($session->queue_version)->toBe(0);
});

it('PK-26, D-672: bila dua penilaian berlaku sekaligus dan alasan tersimpan tidak berlaku lagi, dipilih urutan luar jam buka, pengecualian dokter, jadwal', function () {
    $schedule = ($this->makeSchedule)();
    $this->padang->openingHours()->where('day_of_week', 1)->update(['opens_at' => '07:00', 'closes_at' => '16:00']);
    ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    // Sesi di luar jam buka dan di tanggal libur dokter, ditandai doctor_exception; slot asalnya (09.00) kembali ke pola.
    $session = ($this->session)('2026-12-28', '17:00', '18:00', [
        'practice_schedule_id' => $schedule->id, 'issued_starts_at' => '2026-12-28 02:00:00', 'issued_ends_at' => '2026-12-28 03:00:00',
        'attention_reason' => 'doctor_exception',
    ]);
    ($this->book)($session);
    ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();
    ($this->patchSchedule)($schedule, ['day_of_week' => 1])->assertRedirect()->assertSessionHasNoErrors();

    // Penilaian 1 (di luar jam buka) dan 2 (pengecualian dokter) sama-sama berlaku; yang tersimpan pattern_changed tidak lagi berlaku,
    // jadi dipilih yang pertama menurut urutan luar jam buka, pengecualian dokter, jadwal.
    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('outside_opening_hours');
});

// ------------------------------------------------------------------ nonaktif dan aktif kembali

it('PK-26, D-507: menonaktifkan jadwal membatalkan semua sesi kosong mendatangnya dan menandai yang berpasien', function (array $changes) {
    $schedule = ($this->makeSchedule)();
    app(GenerateSessions::class)->handle();
    ($this->book)(($this->at)('2026-12-28', '09:00'));
    $manual = ($this->session)('2026-12-28', '15:00', '16:00');

    ($this->patchSchedule)($schedule, ['is_active' => false] + $changes)->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe([
        '08:00-09:00 cancelled - v1', '09:00-10:00 open schedule_deactivated v0', '10:00-11:00 cancelled - v1', '15:00-16:00 open - v0',
    ])
        ->and($manual->refresh()->state)->toBe(SessionState::Open)
        ->and(AppointmentSession::query()->where('state', SessionState::Cancelled)->count())->toBe(11)
        ->and(($this->cancelAudits)()->map(fn (Activity $activity): string => $activity->properties['reason'])->unique()->all())->toBe(['schedule_deactivated']);
})->with(['nonaktif saja' => [[]], 'nonaktif dan pola berubah' => [['end_time' => '12:00']]]);

it('PK-26, D-514: mengaktifkan kembali menerbitkan langsung hanya slot yang belum pernah terbit', function () {
    $schedule = ($this->makeSchedule)();
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    ($this->patchSchedule)($schedule, ['is_active' => false])->assertRedirect();

    ($this->patchSchedule)($schedule, ['is_active' => true])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 open - v0', '10:00-11:00 open - v0'])
        ->and(($this->day)('2027-01-04'))->toHaveCount(3)
        ->and(AppointmentSession::query()->count())->toBe(12);
});

it('PK-26: jadwal yang diaktifkan kembali menilai sesi mendatangnya terhadap pola sekarang, kapan pun polanya diubah', function (bool $isPatternChangedEarlier) {
    $schedule = ($this->makeSchedule)(['is_active' => false]);
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)(($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]));
    if ($isPatternChangedEarlier) {
        ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertRedirect();
        // Pola yang diubah selagi jadwal tetap nonaktif tidak memicu apa pun.
        expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 open - v0', '09:00-10:00 open - v0'])->and(($this->day)('2026-12-29'))->toBe([]);
    }

    ($this->patchSchedule)($schedule, ['is_active' => true] + ($isPatternChangedEarlier ? [] : ['day_of_week' => 2]))->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 open pattern_changed v0'])
        ->and(($this->day)('2026-12-29'))->toBe(['08:00-09:00 open - v0', '09:00-10:00 open - v0', '10:00-11:00 open - v0']);
})->with(['diubah bersama aktivasi' => false, 'diubah selagi nonaktif' => true]);

it('PK-26, D-670: mengaktifkan kembali jadwal dengan slot yang sama mengosongkan penanda schedule_deactivated', function () {
    $schedule = ($this->makeSchedule)();
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    ($this->patchSchedule)($schedule, ['is_active' => false])->assertRedirect();
    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('schedule_deactivated');

    ($this->patchSchedule)($schedule, ['is_active' => true])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toContain('09:00-10:00 open - v0')
        ->and($session->refresh()->getRawOriginal('attention_reason'))->toBeNull();
});

it('PK-26, D-670: mengaktifkan kembali jadwal yang polanya berbeda dari slot sesi mengganti penanda menjadi pattern_changed', function () {
    $schedule = ($this->makeSchedule)();
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    ($this->patchSchedule)($schedule, ['is_active' => false])->assertRedirect();

    ($this->patchSchedule)($schedule, ['is_active' => true, 'day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('pattern_changed');
});

it('PK-26, D-514: jadwal baru langsung menerbitkan sesinya dengan syarat yang sama dengan generator', function () {
    ($this->session)('2026-12-28', '08:30', '09:30', ['branch_id' => ($this->makeBranch)('Bukittinggi Uji')->id, 'state' => SessionState::Cancelled]);
    ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2027-01-04']);

    $this->actingAs($this->owner)->postJson(route('staff.schedules.store'), [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00', 'end_time' => '11:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $schedule = PracticeSchedule::query()->sole();
    expect(AppointmentSession::query()->where('practice_schedule_id', $schedule->id)->where('state', SessionState::Open)->where('capacity', 5)->count())->toBe(9)
        ->and(($this->day)('2027-01-04'))->toBe([])
        ->and(app(GenerateSessions::class)->handle())->toBe(0);
});

it('PK-26: jam sesi yang baru dibatalkan dapat dipakai slot baru jadwal yang sama', function () {
    $schedule = ($this->makeSchedule)(['end_time' => '09:00:00']);
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);

    ($this->patchSchedule)($schedule, ['start_time' => '08:30', 'end_time' => '09:30'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '08:30-09:30 open - v0']);
});

it('PK-26: jadwal yang polanya berubah pada praktik nonaktif membatalkan sesi lamanya tanpa menerbitkan yang baru', function () {
    $schedule = ($this->makeSchedule)();
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    $this->padang->update(['is_active' => false]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->actingAs($superadmin)->patchJson(route('staff.schedules.update', $schedule), ['day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1'])->and(AppointmentSession::query()->count())->toBe(1);
});

// ------------------------------------------------------------------ pengecualian dokter

it('PK-26, SCHED-12, D-529: pengecualian dokter membatalkan sesi kosong hasil jadwal pada tanggal itu dan menandai yang berpasien', function () {
    $schedule = ($this->makeSchedule)();
    $bukittinggi = ($this->makeBranch)('Bukittinggi Uji');
    $other = ($this->makeSchedule)(['branch_id' => $bukittinggi->id, 'start_time' => '17:00:00', 'end_time' => '18:00:00']);
    app(GenerateSessions::class)->handle();
    ($this->book)(($this->at)('2026-12-28', '09:00'));
    ($this->session)('2026-12-28', '15:00', '16:00');

    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28', 'reason' => 'Cuti',
    ])->assertRedirect()->assertSessionHasNoErrors();

    // Sesi manual 15.00 dan sesi cabang lain 17.00 tidak disentuh.
    expect(($this->day)('2026-12-28'))->toBe([
        '08:00-09:00 cancelled - v1', '09:00-10:00 open doctor_exception v0', '10:00-11:00 cancelled - v1', '15:00-16:00 open - v0', '17:00-18:00 open - v0',
    ])
        ->and(($this->day)('2027-01-04'))->toBe(['08:00-09:00 open - v0', '09:00-10:00 open - v0', '10:00-11:00 open - v0', '17:00-18:00 open - v0'])
        ->and(($this->cancelAudits)()->map(fn (Activity $activity): array => [$activity->properties['reason'], $activity->properties['before']['practice_schedule_id']])->all())
        ->toBe([['doctor_exception', $schedule->id], ['doctor_exception', $schedule->id]])
        ->and(AppointmentSession::query()->where('practice_schedule_id', $other->id)->where('state', SessionState::Cancelled)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('PK-26, D-529: memindah tanggal pengecualian memproses tanggal baru dan tidak membuka kembali tanggal lama', function () {
    ($this->makeSchedule)();
    app(GenerateSessions::class)->handle();
    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28',
    ])->assertRedirect();
    ($this->book)(($this->at)('2027-01-04', '10:00'));

    $this->patchJson(route('staff.schedule-exceptions.update', ScheduleException::query()->sole()), ['date' => '2027-01-04'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 cancelled - v1', '10:00-11:00 cancelled - v1'])
        ->and(($this->day)('2027-01-04'))->toBe(['08:00-09:00 cancelled - v1', '09:00-10:00 cancelled - v1', '10:00-11:00 open doctor_exception v0']);
});

it('PK-26, D-670, D-671: memindah tanggal pengecualian mengosongkan penanda sesi di tanggal lama dan menandai sesi di tanggal baru', function () {
    $schedule = ($this->makeSchedule)();
    $oldDate = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    $newDate = ($this->session)('2027-01-04', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($oldDate);
    ($this->book)($newDate);
    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($oldDate->refresh()->getRawOriginal('attention_reason'))->toBe('doctor_exception')->and($newDate->refresh()->getRawOriginal('attention_reason'))->toBeNull();

    $this->patchJson(route('staff.schedule-exceptions.update', ScheduleException::query()->sole()), ['date' => '2027-01-04'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['09:00-10:00 open - v0'])
        ->and(($this->day)('2027-01-04'))->toBe(['09:00-10:00 open doctor_exception v0'])
        ->and(Activity::query()->where('subject_type', (new AppointmentSession)->getMorphClass())->count())->toBe(0);
});

it('PK-26, D-529: mengubah alasan pengecualian saja tidak memicu apa pun', function () {
    $schedule = ($this->makeSchedule)();
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'date' => '2026-12-28', 'reason' => 'Lama']);
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);

    $this->actingAs($this->owner)->patchJson(route('staff.schedule-exceptions.update', $exception), ['reason' => 'Cuti'])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->day)('2026-12-28'))->toBe(['08:00-09:00 open - v0']);
});

// ------------------------------------------------------------------ onboarding

dataset('baris kedua berpasien', ['sesi lama kosong' => false, 'sesi lama baris kedua berpasien' => true]);

it('PK-26, SCHED-10, D-642: dua jadwal bertukar jam lewat onboarding diterima bila sesi lamanya kosong, ditolak tanpa perubahan bila berpasien', function (bool $hasPatient) {
    $assistant = User::factory()->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'assistant_user_id' => $assistant->id]);
    $first = ($this->makeSchedule)(['end_time' => '10:00:00']);
    $second = ($this->makeSchedule)(['start_time' => '10:00:00', 'end_time' => '12:00:00']);
    app(GenerateSessions::class)->handle();
    if ($hasPatient) {
        ($this->book)(($this->at)('2026-12-28', '10:00'));
    }
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $row = fn (PracticeSchedule $schedule, string $start, string $end): array => [
        'id' => $schedule->id, 'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ];

    $response = $this->actingAs($assistant)->postJson(route('staff.onboarding.complete', $assignment), [
        'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
        'practice_schedules' => [$row($first, '10:00', '12:00'), $row($second, '08:00', '10:00')],
    ]);

    if ($hasPatient) {
        $response->assertUnprocessable()->assertJsonPath('errors', [
            'practice_schedules.0.start_time' => ['Jam praktik bertumpang tindih dengan sesi lain dokter ini pada Senin, 28 Desember 2026. Silakan pilih jam lain.'],
        ]);
        expect(AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before)
            ->and($first->refresh()->start_time)->toBe('08:00:00')
            ->and($assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);
        $this->assertDatabaseCount('activity_log', 0);

        return;
    }

    $response->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->day)('2026-12-28'))->toBe([
        '08:00-09:00 cancelled - v1', '08:00-09:00 open - v0', '09:00-10:00 cancelled - v1', '09:00-10:00 open - v0',
        '10:00-11:00 cancelled - v1', '10:00-11:00 open - v0', '11:00-12:00 cancelled - v1', '11:00-12:00 open - v0',
    ])->and($assignment->refresh()->status)->toBe(AssignmentStatus::Active);
})->with('baris kedua berpasien');

it('PK-26, D-514: jadwal baru dari onboarding langsung terbit; onboarding yang ditolak tidak menerbitkan apa pun', function (bool $isValid) {
    $assistant = User::factory()->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'assistant_user_id' => $assistant->id]);
    $row = ['day_of_week' => 1, 'session_duration_minutes' => 60, 'default_capacity' => 5];

    $response = $this->actingAs($assistant)->postJson(route('staff.onboarding.complete', $assignment), [
        'late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true,
        'practice_schedules' => [$row + ['start_time' => '08:00', 'end_time' => '10:00'], $row + ['start_time' => $isValid ? '10:00' : '09:00', 'end_time' => '11:00']],
    ]);

    $isValid ? $response->assertRedirect()->assertSessionHasNoErrors() : $response->assertUnprocessable();
    expect(AppointmentSession::query()->count())->toBe($isValid ? 12 : 0);
})->with(['semua baris sah' => true, 'dua baris bentrok' => false]);

// ------------------------------------------------------------------ penolakan dan jumlah query

it('PK-26: simpanan yang ditolak karena hak atau validasi tidak mengubah sesi', function (string $case) {
    $schedule = ($this->makeSchedule)();
    ($this->session)('2026-12-28', '08:00', '09:00', ['practice_schedule_id' => $schedule->id]);
    $blocker = ($this->session)('2026-12-29', '08:30', '09:30', ['branch_id' => ($this->makeBranch)('Bukittinggi Uji')->id]);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $stranger = User::factory()->doctor()->withCurrentConsent()->create();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    match ($case) {
        'dokter lain' => $this->actingAs($stranger)->patchJson(route('staff.schedules.update', $schedule), ['day_of_week' => 2])->assertNotFound(),
        'pasien' => $this->actingAs($patient)->patchJson(route('staff.schedules.update', $schedule), ['day_of_week' => 2])->assertForbidden(),
        'bentrok' => ($this->patchSchedule)($schedule, ['day_of_week' => 2])->assertUnprocessable()->assertJsonValidationErrors(['start_time']),
        'di luar jam buka' => ($this->patchSchedule)($schedule, ['day_of_week' => 7])->assertUnprocessable()->assertJsonValidationErrors(['start_time']),
        'durasi melebihi blok' => ($this->patchSchedule)($schedule, ['session_duration_minutes' => 200])->assertUnprocessable()->assertJsonValidationErrors(['session_duration_minutes']),
    };

    expect(AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before)
        ->and($blocker->refresh()->state)->toBe(SessionState::Open)
        ->and($schedule->refresh()->day_of_week)->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter lain', 'pasien', 'bentrok', 'di luar jam buka', 'durasi melebihi blok']);

it('PK-26: jumlah bacaan pemicu pola tidak bertambah dengan jumlah sesi yang dibatalkan', function () {
    $reads = function (int $sessions): array {
        $schedule = ($this->makeSchedule)(['day_of_week' => 6, 'start_time' => '07:00:00', 'end_time' => '20:00:00']);
        foreach (range(1, $sessions) as $hour) {
            ($this->session)('2026-12-26', sprintf('%02d:00', 6 + $hour), sprintf('%02d:00', 7 + $hour), ['practice_schedule_id' => $schedule->id]);
        }
        [$counted, $audit] = [[], 0];
        $isRecording = true;
        DB::listen(function (QueryExecuted $query) use (&$counted, &$audit, &$isRecording): void {
            if (! $isRecording || ! str_starts_with($query->sql, 'select')) {
                return;
            }
            // Dikecualikan: hanya dua bacaan keberadaan dokter dan cabang milik penulis audit (`ResolveActivityPracticePairs`, `ResolveActivityBranchIds`).
            if (preg_match('/^select `id` from `(doctors|branches)` where `id` in \([?\d, ]+\)$/', $query->sql) === 1) {
                $audit++;

                return;
            }
            // Daftar id ditulis langsung di SQL; yang dibandingkan jumlah dan bentuk query, bukan isi daftarnya.
            $counted[] = preg_replace('/ in \([\d, ]+\)/', ' in (ids)', $query->sql);
        });
        ($this->patchSchedule)($schedule, ['is_active' => false])->assertRedirect();
        $isRecording = false;
        expect(($this->cancelAudits)())->toHaveCount($sessions);
        Activity::query()->delete();
        AppointmentSession::query()->delete();
        $schedule->delete();

        return [$counted, $audit];
    };
    $reads(2); // pemanasan: cache izin

    [[$small], [$large]] = [$reads(2), $reads(10)];

    expect($large)->toBe($small)->and(collect($large)->filter(fn (string $sql): bool => str_contains($sql, 'nowait')))->toHaveCount(1);
});
