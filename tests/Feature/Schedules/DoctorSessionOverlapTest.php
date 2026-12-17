<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * PK-22, SCHED-10, D-489, D-642, D-643 (domains/03-schedule-sessions/spec.md §4, data.md §2): sesi satu dokter tidak boleh beririsan di
 * cabang mana pun. Pembanding = sesi tersimpan yang tidak Dibatalkan dan slot jadwal aktif yang masih akan terbit.
 *
 * Sekarang Minggu 2036-11-09 07.00 WIB; Senin berikutnya 2036-11-10.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya
    $this->makeBranch = function (string $name, string $timezone = 'Asia/Jakarta'): Branch {
        $branch = Branch::factory()->withOpeningHours()->create(['name' => $name, 'timezone' => $timezone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);

        return $branch;
    };
    $this->padang = ($this->makeBranch)('Padang Uji');
    $this->bukittinggi = ($this->makeBranch)('Bukittinggi Uji');
    // Jadwal Senin yang sudah tersimpan; bawaan Padang 08.00-12.00, lama sesi 60 menit.
    $this->saved = fn (array $changes = []): PracticeSchedule => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1,
        'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60,
    ], $changes));
    $this->session = fn (string $startsAt, string $endsAt, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ], $changes));
    $this->storeSchedule = fn (string $start, string $end, array $changes = []) => $this->actingAs($this->owner)
        ->postJson(route('staff.schedules.store'), array_replace([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'day_of_week' => 1,
            'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60, 'default_capacity' => 5,
        ], $changes));
    $this->storeSession = fn (string $start, string $end, array $changes = []) => $this->actingAs($this->owner)
        ->postJson(route('staff.sessions.store'), array_replace([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'date' => '2036-11-10',
            'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
        ], $changes));
    $this->scheduleMessage = fn (string $date): array => ['start_time' => ["Jam praktik bertumpang tindih dengan sesi lain dokter ini pada {$date}. Silakan pilih jam lain."]];
    $this->sessionMessage = ['start_time' => ['Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.']];
});

// ------------------------------------------------------------------ jadwal mingguan

it('PK-22, D-489, D-642: jadwal baru yang beririsan dengan jadwal dokter di cabang lain ditolak tanpa data atau audit, tepat bersambung diterima', function (string $start, string $end, bool $accepted) {
    ($this->saved)();

    $response = ($this->storeSchedule)($start, $end);

    if ($accepted) {
        $response->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('practice_schedules', 2);

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 10 November 2036'));
    expect($response->getContent())->not->toContain('Padang')->not->toContain('08.00');
    $this->assertDatabaseCount('practice_schedules', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'beririsan di akhir' => ['11:00', '13:00', false], 'beririsan di awal' => ['07:00', '09:00', false],
    'di dalam' => ['09:00', '10:00', false], 'melingkupi' => ['07:00', '13:00', false],
    'tepat sesudah' => ['12:00', '14:00', true], 'tepat sebelum' => ['06:00', '08:00', true],
]);

it('PK-22, D-489: jam jadwal dibandingkan dalam UTC antara WIB, WITA, dan WIT', function (string $timezone, string $start, string $end, bool $accepted) {
    ($this->saved)();
    $branch = ($this->makeBranch)('Cabang Timur Uji', $timezone);

    $response = ($this->storeSchedule)($start, $end, ['branch_id' => $branch->id]);

    $accepted ? $response->assertRedirect()->assertSessionHasNoErrors()
        : $response->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 10 November 2036'));
})->with([
    'WITA 10-12 = 09-11 WIB' => ['Asia/Makassar', '10:00', '12:00', false],
    'WITA 13-15 = 12-14 WIB' => ['Asia/Makassar', '13:00', '15:00', true],
    'WIT 12-14 = 10-12 WIB' => ['Asia/Jayapura', '12:00', '14:00', false],
    'WIT 08-10 = 06-08 WIB' => ['Asia/Jayapura', '08:00', '10:00', true],
]);

it('PK-22, D-642: jadwal dibandingkan dengan sesi manual menurut statusnya dan pesan menyebut tanggal bentrok paling awal', function (SessionState $state, bool $accepted) {
    // 09.30-10.00 WIB pada Senin kedua dan ketiga.
    ($this->session)('2036-11-24 02:30:00', '2036-11-24 03:00:00', ['state' => $state]);
    ($this->session)('2036-11-17 02:30:00', '2036-11-17 03:00:00', ['state' => $state]);

    $response = ($this->storeSchedule)('08:00', '12:00', ['branch_id' => $this->padang->id]);

    $accepted ? $response->assertRedirect()->assertSessionHasNoErrors()
        : $response->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 17 November 2036'));
})->with([
    'Dibuka' => [SessionState::Open, false], 'Ditutup' => [SessionState::Closed, false], 'Dibatalkan' => [SessionState::Cancelled, true],
]);

it('PK-22, D-642: sesi yang terbit dari jadwal itu sendiri tidak menolak perubahan jam atau lama sesinya', function (array $changes) {
    $schedule = ($this->saved)();
    $this->artisan('app:generate-sessions')->assertSuccessful();

    $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $schedule), $changes)
        ->assertRedirect()->assertSessionHasNoErrors();
})->with([
    'lama sesi' => [['session_duration_minutes' => 90]], 'jam mulai' => [['start_time' => '08:30']], 'jam selesai' => [['end_time' => '13:00']],
]);

it('PK-22, D-642: ubah jadwal tetap ditolak oleh sesi manual dan oleh sesi terbit milik jadwal lain yang kini nonaktif', function (string $source) {
    $schedule = ($this->saved)();
    $this->artisan('app:generate-sessions')->assertSuccessful();
    $other = $source === 'manual' ? null : ($this->saved)(['branch_id' => $this->bukittinggi->id, 'is_active' => false]);
    ($this->session)('2036-11-10 05:30:00', '2036-11-10 06:00:00', ['practice_schedule_id' => $other?->id]);
    $before = $schedule->refresh()->getRawOriginal();

    $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $schedule), ['end_time' => '13:00'])
        ->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 10 November 2036'));

    expect($schedule->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['manual', 'jadwal lain']);

it('PK-22, D-642: memperpanjang lama sesi ke jam jadwal cabang lain ditolak walau slot berjam mulai sama sudah terbit', function () {
    $schedule = ($this->saved)(['end_time' => '09:00:00']);
    ($this->saved)(['branch_id' => $this->bukittinggi->id, 'start_time' => '09:00:00', 'end_time' => '10:00:00']);
    $this->artisan('app:generate-sessions')->assertSuccessful();

    $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $schedule), ['end_time' => '09:30', 'session_duration_minutes' => 90])
        ->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 10 November 2036'));
});

it('PK-22, D-642: ubah kuota atau menonaktifkan jadwal yang sudah bentrok diterima, mengaktifkan kembali diperiksa', function () {
    ($this->saved)();
    $schedule = ($this->saved)(['branch_id' => $this->bukittinggi->id]);
    $update = fn (array $changes) => $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $schedule), $changes);

    $update(['default_capacity' => 7])->assertRedirect()->assertSessionHasNoErrors();
    $update(['is_active' => false])->assertRedirect()->assertSessionHasNoErrors();
    $update(['start_time' => '08:30'])->assertRedirect()->assertSessionHasNoErrors();
    $update(['is_active' => true])->assertUnprocessable()->assertJsonPath('errors', ($this->scheduleMessage)('Senin, 10 November 2036'));

    expect($schedule->refresh()->is_active)->toBeFalse()->and($schedule->default_capacity)->toBe(7);
    $this->assertDatabaseCount('activity_log', 3);
});

it('PK-22, D-642: jadwal dokter lain, jadwal nonaktif, praktik nonaktif, dan hari lain tidak menghalangi', function (string $case) {
    match ($case) {
        'dokter lain' => ($this->saved)(['doctor_id' => Doctor::factory()->create()->id]),
        'jadwal nonaktif' => ($this->saved)(['is_active' => false]),
        'praktik nonaktif' => [($this->saved)(), DoctorBranch::query()->where('branch_id', $this->padang->id)->update(['is_active' => false])],
        'cabang nonaktif' => [($this->saved)(), $this->padang->update(['is_active' => false])],
        'hari lain' => ($this->saved)(['day_of_week' => 2]),
    };

    ($this->storeSchedule)('08:00', '12:00')->assertRedirect()->assertSessionHasNoErrors();
})->with(['dokter lain', 'jadwal nonaktif', 'praktik nonaktif', 'cabang nonaktif', 'hari lain']);

it('PK-22, D-642: sisa blok yang tidak menjadi slot bebas dipakai jadwal lain', function () {
    // 08.00-10.00 dengan lama sesi 45 menit menghasilkan slot sampai 09.30; sisanya bebas.
    ($this->saved)(['end_time' => '10:00:00', 'session_duration_minutes' => 45]);

    ($this->storeSchedule)('09:00', '10:00', ['session_duration_minutes' => 30])->assertUnprocessable();
    ($this->storeSchedule)('09:30', '10:30', ['session_duration_minutes' => 30])->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-642: slot pada tanggal pengecualian dan slot hari ini yang sudah lewat tidak menghalangi jadwal lain', function (string $case) {
    config(['clinic.booking_horizon_months' => 0]); // Hanya hari ini (Senin) yang masih terbit.
    $this->travelTo(CarbonImmutable::parse($case === 'sudah lewat' ? '2036-11-10 02:30:00' : '2036-11-10 00:00:00', 'UTC'));
    ($this->saved)(['end_time' => '10:00:00']);
    if ($case === 'pengecualian') {
        ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10']);
    }

    $response = ($this->storeSchedule)('09:40', '10:40');

    $case === 'masih akan terbit' ? $response->assertUnprocessable() : $response->assertRedirect()->assertSessionHasNoErrors();
})->with(['masih akan terbit', 'pengecualian', 'sudah lewat']);

it('PK-22, D-642: jadwal pada praktik nonaktif tidak diperiksa saat disimpan karena tidak akan terbit', function () {
    ($this->saved)();
    DoctorBranch::query()->where('branch_id', $this->bukittinggi->id)->update(['is_active' => false]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->actingAs($superadmin)->postJson(route('staff.schedules.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'day_of_week' => 1, 'start_time' => '08:00',
        'end_time' => '12:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ])->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-90: petugas tanpa hak mendapat 404, bukan galat bentrok, pada jadwal dan sesi dokter lain', function () {
    ($this->saved)();
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();
    ($this->storeSchedule)('08:00', '12:00')->assertUnprocessable();

    $this->actingAs($outsider)->postJson(route('staff.schedules.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'day_of_week' => 1, 'start_time' => '08:00',
        'end_time' => '12:00', 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ])->assertNotFound();
    $this->postJson(route('staff.sessions.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->bukittinggi->id, 'date' => '2036-11-10', 'start_time' => '08:00',
        'end_time' => '09:00', 'capacity' => 5,
    ])->assertNotFound();
});

it('PK-22, D-642: jumlah query simpan jadwal tetap walau masa terbit dan jumlah jadwal bertambah', function () {
    $count = function (int $months, string $start, string $end): int {
        config(['clinic.booking_horizon_months' => $months]);
        DB::flushQueryLog();
        ($this->storeSchedule)($start, $end)->assertRedirect()->assertSessionHasNoErrors();

        return count(DB::getQueryLog());
    };
    ($this->saved)();
    DB::enableQueryLog();
    $count(1, '06:00', '07:00'); // Permintaan pertama juga memuat cache izin.
    $first = $count(1, '12:00', '13:00');
    foreach ([2, 3, 4] as $day) {
        ($this->saved)(['day_of_week' => $day]);
    }

    expect($count(12, '13:00', '15:00'))->toBe($first);
});

it('PK-22, D-100: kunci dokter adalah query pertama transaksi pada simpan jadwal dan pengecualian', function (string $kind, bool $isUpdate) {
    $schedule = ($this->saved)();
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10']);
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    $this->actingAs($this->owner);
    match ([$kind, $isUpdate]) {
        ['jadwal', false] => ($this->storeSchedule)('12:00', '13:00'),
        ['jadwal', true] => $this->patchJson(route('staff.schedules.update', $schedule), ['default_capacity' => 6]),
        ['pengecualian', false] => $this->postJson(route('staff.schedule-exceptions.store'), ['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-17']),
        ['pengecualian', true] => $this->patchJson(route('staff.schedule-exceptions.update', $exception), ['date' => '2036-11-17']),
    };

    expect($reads[0])->toContain('`doctors`')->toContain('for update');
})->with(['jadwal', 'pengecualian'])->with([false, true]);

// ------------------------------------------------------------------ sesi manual, ubah, buka kembali

it('PK-22, D-642: sesi manual ditolak oleh slot jadwal cabang lain yang belum terbit, tepat bersambung diterima', function (string $start, string $end, bool $accepted) {
    ($this->saved)();

    $response = ($this->storeSession)($start, $end);

    if ($accepted) {
        $response->assertRedirect()->assertSessionHasNoErrors();

        return;
    }
    $response->assertUnprocessable()->assertJsonPath('errors', $this->sessionMessage);
    $this->assertDatabaseCount('appointment_sessions', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([['11:30', '12:30', false], ['07:30', '08:10', false], ['12:00', '13:00', true], ['07:20', '08:00', true]]);

it('PK-22, D-489: sesi manual WITA dibandingkan dengan slot WIB dalam UTC', function (string $start, string $end, bool $accepted) {
    ($this->saved)();
    $branch = ($this->makeBranch)('Makassar Uji', 'Asia/Makassar');

    $response = ($this->storeSession)($start, $end, ['branch_id' => $branch->id]);

    $accepted ? $response->assertRedirect()->assertSessionHasNoErrors() : $response->assertUnprocessable()->assertJsonPath('errors', $this->sessionMessage);
})->with([['10:00', '12:00', false], ['13:00', '14:00', true], ['08:00', '09:00', true]]);

it('PK-22, D-642: sesi manual bebas di tanggal pengecualian, sisa blok, jadwal nonaktif, praktik nonaktif, dan sebagai sesi Dibatalkan', function (string $case) {
    $schedule = ($this->saved)(['end_time' => '10:00:00', 'session_duration_minutes' => 45]);
    [$start, $end, $changes] = ['09:00', '09:30', []];
    match ($case) {
        'pengecualian' => ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10']),
        'sisa blok' => [$start, $end] = ['09:30', '10:00'],
        'jadwal nonaktif' => $schedule->update(['is_active' => false]),
        'praktik nonaktif' => DoctorBranch::query()->where('branch_id', $this->padang->id)->update(['is_active' => false]),
        'calon Dibatalkan' => $changes = ['state' => 'cancelled'],
    };

    ($this->storeSession)($start, $end, $changes)->assertRedirect()->assertSessionHasNoErrors();
})->with(['pengecualian', 'sisa blok', 'jadwal nonaktif', 'praktik nonaktif', 'calon Dibatalkan']);

it('PK-22, D-642: slot yang akan dilewati generator karena sesi tersimpan tidak menghalangi sesi manual lain', function () {
    ($this->saved)(['end_time' => '09:00:00']);
    ($this->session)('2036-11-10 01:30:00', '2036-11-10 01:45:00'); // 08.30-08.45 WIB membuat slot 08.00-09.00 dilewati.

    ($this->storeSession)('08:00', '08:30')->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-642: slot hari ini yang sudah mulai tidak menghalangi sesi manual', function () {
    ($this->saved)();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 04:10:00', 'UTC')); // 11.10 WIB, slot terakhir 11.00-12.00.

    ($this->storeSession)('11:30', '11:50')->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-642: ubah jam mengabaikan sesi itu sendiri dan slot asalnya, tetapi tidak slot lain jadwal itu', function () {
    $schedule = ($this->saved)();
    $session = ($this->session)('2036-11-10 01:00:00', '2036-11-10 02:00:00', ['branch_id' => $this->padang->id, 'practice_schedule_id' => $schedule->id]);
    $before = $session->refresh()->getRawOriginal();

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['start_time' => '08:10', 'end_time' => '09:10'])
        ->assertUnprocessable()->assertJsonPath('errors', $this->sessionMessage);
    expect($session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $this->patchJson(route('staff.sessions.update', $session), ['start_time' => '08:10'])->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-642: pindah tanggal ke hari jadwal lain ditolak oleh slot yang belum terbit', function () {
    ($this->saved)();
    $session = ($this->session)('2036-11-11 02:00:00', '2036-11-11 03:00:00');

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['date' => '2036-11-10'])
        ->assertUnprocessable()->assertJsonPath('errors', $this->sessionMessage);
});

it('PK-22, D-642: membuka kembali sesi manual di jam slot yang belum terbit ditolak, sesi hasil jadwal di slotnya sendiri diterima', function (bool $isFromSchedule) {
    $schedule = ($this->saved)();
    $session = ($this->session)('2036-11-10 01:00:00', '2036-11-10 02:00:00', [
        'practice_schedule_id' => $isFromSchedule ? $schedule->id : null, 'state' => SessionState::Cancelled,
    ]);

    $response = $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['state' => 'open']);

    $isFromSchedule ? $response->assertRedirect()->assertSessionHasNoErrors() : $response->assertUnprocessable()->assertJsonPath('errors', $this->sessionMessage);
})->with([false, true]);

it('PK-22, D-642: ubah kuota sesi yang sudah bentrok dengan slot jadwal tetap diterima', function () {
    ($this->saved)();
    $session = ($this->session)('2036-11-10 01:00:00', '2036-11-10 02:00:00');

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['capacity' => 6])->assertRedirect()->assertSessionHasNoErrors();
});

// ------------------------------------------------------------------ pengecualian jadwal

it('PK-22, D-643: menambah pengecualian dan mengubah alasannya tidak pernah ditolak karena bentrok', function () {
    ($this->saved)();
    ($this->session)('2036-11-10 02:00:00', '2036-11-10 03:00:00');
    ($this->saved)(['branch_id' => $this->bukittinggi->id]);

    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->patchJson(route('staff.schedule-exceptions.update', ScheduleException::query()->sole()), ['date' => '2036-11-10', 'reason' => 'Cuti'])
        ->assertRedirect()->assertSessionHasNoErrors();
});

it('PK-22, D-643: memindahkan tanggal pengecualian ditolak bila slot di tanggal lama beririsan dengan sesi atau slot lain', function (string $source) {
    ($this->saved)();
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10', 'reason' => 'Cuti']);
    $source === 'sesi' ? ($this->session)('2036-11-10 02:00:00', '2036-11-10 03:00:00')
        : ($this->saved)(['branch_id' => $this->bukittinggi->id, 'start_time' => '11:00:00', 'end_time' => '13:00:00']);
    $before = $exception->refresh()->getRawOriginal();

    $response = $this->actingAs($this->owner)->patchJson(route('staff.schedule-exceptions.update', $exception), ['date' => '2036-11-11']);

    $response->assertUnprocessable()->assertJsonPath('errors', [
        'date' => ['Tanggal pengecualian tidak dapat dipindah karena jadwal pada Senin, 10 November 2036 bertumpang tindih dengan sesi lain dokter ini.'],
    ]);
    expect($response->getContent())->not->toContain('Bukittinggi')
        ->and($exception->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['sesi', 'slot jadwal']);

it('PK-22, D-643: memindahkan tanggal pengecualian diterima bila tanggal lama tidak bentrok', function (string $case) {
    $schedule = ($this->saved)();
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->padang->id, 'date' => '2036-11-10']);
    match ($case) {
        'tepat bersambung' => ($this->session)('2036-11-10 05:00:00', '2036-11-10 06:00:00'),
        'sesi Dibatalkan' => ($this->session)('2036-11-10 02:00:00', '2036-11-10 03:00:00', ['state' => SessionState::Cancelled]),
        'sesi terbitan jadwal itu sendiri' => ($this->session)('2036-11-10 01:30:00', '2036-11-10 02:30:00', ['branch_id' => $this->padang->id, 'practice_schedule_id' => $schedule->id]),
        'bentrok hanya di tanggal baru' => ($this->session)('2036-11-17 02:00:00', '2036-11-17 03:00:00'),
        'tanggal lama sudah lewat' => [($this->session)('2036-11-10 02:00:00', '2036-11-10 03:00:00'), $this->travelTo(CarbonImmutable::parse('2036-11-11 00:00:00', 'UTC'))],
    };

    $this->actingAs($this->owner)->patchJson(route('staff.schedule-exceptions.update', $exception), ['date' => '2036-11-17'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($exception->refresh()->date->toDateString())->toBe('2036-11-17');
})->with(['tepat bersambung', 'sesi Dibatalkan', 'sesi terbitan jadwal itu sendiri', 'bentrok hanya di tanggal baru', 'tanggal lama sudah lewat']);
