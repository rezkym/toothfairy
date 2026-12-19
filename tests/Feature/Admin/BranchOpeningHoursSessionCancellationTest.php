<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

/**
 * PK-26, D-503, D-507, D-529, D-530 (domains/03-schedule-sessions/spec.md §Jam buka cabang dan horizon sesi): perubahan jam buka mingguan atau
 * pengecualian jam buka membatalkan sesi kosong mendatang di luar jam buka baru pada setiap tanggal yang jam bukanya menyempit, dan menandai
 * yang berpasien.
 *
 * Sekarang Senin 21 Desember 2026 pukul 10.00 WIB. Cabang Padang buka Senin-Sabtu 07.00-21.00; drg. Sari praktik di Padang dan Bukittinggi.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 03:00:00', 'UTC'));
    Notification::fake();
    $this->sari = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Akun Sari Uji'])->doctor()->sole();
    $this->makeBranch = function (string $name): Branch {
        $branch = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['name' => $name, 'address' => 'Jalan Tetap 1', 'timezone' => 'Asia/Jakarta']);
        $branch->openingHours()->where('day_of_week', 7)->delete();
        DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $branch->id]);

        return $branch;
    };
    $this->padang = ($this->makeBranch)('Padang Uji');
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->padang)->create(['name' => 'Akun Admin Uji']);
    $this->session = fn (string $date, string $start, string $end, array $changes = []): AppointmentSession => AppointmentSession::factory()->create(array_replace([
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id,
        'starts_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$start}", 'Asia/Jakarta')),
        'ends_at' => ClinicClock::toUtc(CarbonImmutable::parse("{$date} {$end}", 'Asia/Jakarta')),
    ], $changes));
    $this->book = fn (AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->create(['name' => 'Budi Uji']))->create(['appointment_session_id' => $session->id, 'status' => $status]);
    /** Simpan jam mingguan: semua hari buka 07.00-21.00 kecuali Minggu, lalu ditimpa `$changes` (null = tutup). */
    $this->saveWeekly = function (array $changes) {
        $days = array_replace(array_fill_keys(range(1, 6), ['07:00', '21:00']), [7 => null], $changes);

        return $this->actingAs($this->admin)->putJson("/admin/branches/{$this->padang->id}/opening-hours", [
            'days' => array_map(fn (int $day): array => [
                'day_of_week' => $day, 'is_open' => $days[$day] !== null, 'opens_at' => $days[$day][0] ?? null, 'closes_at' => $days[$day][1] ?? null,
            ], range(1, 7)),
        ]);
    };
    $this->exceptionUrl = fn (?BranchOpeningException $exception = null): string => "/admin/branches/{$this->padang->id}/opening-exceptions".($exception === null ? '' : "/{$exception->id}");
    $this->closed = fn (string $date): array => ['date' => $date, 'is_closed' => true, 'opens_at' => null, 'closes_at' => null, 'reason' => null];
    $this->longer = fn (string $date, string $opens, string $closes): array => ['date' => $date, 'is_closed' => false, 'opens_at' => $opens, 'closes_at' => $closes, 'reason' => null];
    /** "keadaan alasan versi" satu sesi. */
    $this->is = fn (AppointmentSession $session): string => implode(' ', [
        $session->refresh()->state->value, $session->getRawOriginal('attention_reason') ?? '-', 'v'.$session->queue_version,
    ]);
});

const CANCELLED = 'cancelled - v1';
const MARKED = 'open outside_opening_hours v0';
const UNTOUCHED = 'open - v0';

// ------------------------------------------------------------------ jam mingguan

it('PK-26, D-503, D-507: jam mingguan menyempit membatalkan sesi kosong di luar jam buka baru, manual maupun hasil jadwal, dan menandai yang berpasien', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60]);
    $inside = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    $fromSchedule = ($this->session)('2026-12-28', '10:00', '11:00', ['practice_schedule_id' => $schedule->id]);
    $crossing = ($this->session)('2027-01-04', '09:30', '10:30');
    $manual = ($this->session)('2026-12-28', '15:00', '16:00');
    $occupied = ($this->session)('2026-12-28', '16:00', '17:00');
    $tuesday = ($this->session)('2026-12-29', '15:00', '16:00');
    $otherBranch = ($this->session)('2026-12-28', '18:00', '19:00', ['branch_id' => ($this->makeBranch)('Bukittinggi Uji')->id]);
    $appointment = ($this->book)($occupied);

    ($this->saveWeekly)([1 => ['07:00', '10:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect(array_map($this->is, [$inside, $fromSchedule, $crossing, $manual, $occupied, $tuesday, $otherBranch]))
        ->toBe([UNTOUCHED, CANCELLED, CANCELLED, CANCELLED, MARKED, UNTOUCHED, UNTOUCHED])
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(AppointmentSession::query()->count())->toBe(7);
    Notification::assertNothingSent();
});

it('PK-26, D-530, BR-06: pembatalan karena jam buka dicatat di kelompok Jadwal & sesi dan tampil di halaman Audit log dengan labelnya', function () {
    $session = ($this->session)('2026-12-28', '15:00', '16:00', ['capacity' => 4]);

    ($this->saveWeekly)([1 => ['07:00', '10:00']])->assertRedirect()->assertSessionHasNoErrors();

    $snapshot = [
        'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'practice_schedule_id' => null,
        'starts_at' => '2026-12-28T08:00:00.000000Z', 'ends_at' => '2026-12-28T09:00:00.000000Z', 'capacity' => 4, 'state' => 'open',
    ];
    $activity = Activity::query()->where('log_name', 'schedules')->sole();
    expect($activity->description)->toBe('auto_cancel_session')
        ->and($activity->causer->is($this->admin))->toBeTrue()->and($activity->subject->is($session))->toBeTrue()
        ->and($activity->properties->toArray())->toEqual([
            'doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'reason' => 'outside_opening_hours',
            'before' => $snapshot, 'after' => ['state' => 'cancelled'] + $snapshot,
        ]);
    $row = $this->actingAs($this->admin)->get('/admin/audit-log?log_name=schedules')->assertOk()->inertiaProps('logs.data')[0];
    expect($row['action_label'])->toBe('Batalkan sesi otomatis')->and($row['log_label'])->toBe('Jadwal & sesi')
        ->and($row['detail']['info'])->toEqual(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'reason' => 'outside_opening_hours'])
        ->and($row['detail']['before']['state'])->toBe('open')->and($row['detail']['after']['state'])->toBe('cancelled');
});

it('PK-26, D-639: sesi yang hanya berisi pasien Tidak Hadir dibatalkan dan pendaftarannya tidak berubah; yang menunggu persetujuan ditandai', function () {
    [$noShow, $pending] = [($this->session)('2026-12-28', '15:00', '16:00'), ($this->session)('2026-12-28', '16:00', '17:00')];
    $appointments = [($this->book)($noShow, AppointmentStatus::NoShow), ($this->book)($pending, AppointmentStatus::PendingApproval)];

    ($this->saveWeekly)([1 => null])->assertRedirect()->assertSessionHasNoErrors();

    expect([($this->is)($noShow), ($this->is)($pending)])->toBe([CANCELLED, MARKED])
        ->and($appointments[0]->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($appointments[1]->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
});

it('PK-26: sesi yang sedang berjalan atau sudah Dibatalkan tidak disentuh saat jam buka menyempit', function () {
    $running = ($this->session)('2026-12-21', '09:30', '10:30');
    $cancelled = ($this->session)('2026-12-28', '15:00', '16:00', ['state' => SessionState::Cancelled, 'queue_version' => 3]);

    ($this->saveWeekly)([1 => null])->assertRedirect()->assertSessionHasNoErrors();

    expect([($this->is)($running), ($this->is)($cancelled)])->toBe([UNTOUCHED, 'cancelled - v3']);
});

it('PK-26, D-503: sesi yang sejak dulu di luar jam buka ikut diproses bila jam buka tanggalnya menyempit, dibiarkan bila sama atau melebar', function (string $closesAt, string $expected) {
    $this->padang->openingHours()->where('day_of_week', 1)->update(['opens_at' => '08:00', 'closes_at' => '16:00']);
    $outsideBefore = ($this->session)('2026-12-28', '19:00', '20:00');
    $cancelled = ($this->session)('2026-12-28', '15:00', '16:00', ['state' => SessionState::Cancelled]);
    // Selasa ikut disimpan dengan jam yang sama: tanggal yang tidak menyempit tidak diproses.
    $this->padang->openingHours()->where('day_of_week', 2)->update(['opens_at' => '08:00', 'closes_at' => '16:00']);
    $sameDay = ($this->session)('2026-12-29', '19:00', '20:00');

    ($this->saveWeekly)([1 => ['08:00', $closesAt], 2 => ['08:00', '16:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect([($this->is)($outsideBefore), ($this->is)($cancelled), ($this->is)($sameDay)])->toBe([$expected, 'cancelled - v0', UNTOUCHED]);
})->with(['menyempit sampai 14.00' => ['14:00', CANCELLED], 'melebar sampai 17.00' => ['17:00', UNTOUCHED]]);

it('PK-26, D-503: jam buka yang bergeser (satu ujung melebar, ujung lain menyempit) dihitung menyempit', function () {
    [$early, $late] = [($this->session)('2026-12-28', '07:00', '08:00'), ($this->session)('2026-12-28', '20:00', '21:00')];

    ($this->saveWeekly)([1 => ['08:00', '22:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect([($this->is)($early), ($this->is)($late)])->toBe([CANCELLED, UNTOUCHED]);
});

it('PK-26, D-515: menghapus semua jam mingguan membuat setiap hari tutup, sehingga semua sesi mendatang cabang itu diproses', function () {
    [$empty, $occupied] = [($this->session)('2026-12-28', '09:00', '10:00'), ($this->session)('2026-12-29', '10:00', '11:00')];
    ($this->book)($occupied);

    ($this->saveWeekly)(array_fill_keys(range(1, 7), null))->assertRedirect()->assertSessionHasNoErrors();

    expect($this->padang->openingHours()->count())->toBe(0)
        ->and([($this->is)($empty), ($this->is)($occupied)])->toBe([CANCELLED, MARKED]);
});

it('PK-26, D-515, D-684: jam buka yang diisi pertama kali memproses semua sesi mendatang di luar jam buka baru, termasuk pada hari yang tidak diisi', function () {
    $this->padang->openingHours()->delete();
    // Pengecualian pada cabang "belum diatur" belum berlaku; sesudah jam mingguan diisi, tanggal itu memakai pengecualiannya.
    BranchOpeningException::factory()->open('08:00', '20:00')->create(['branch_id' => $this->padang->id, 'date' => '2027-01-11']);
    [$inside, $evening, $nextEvening, $occupied, $closedDay, $longerDate] = [
        ($this->session)('2026-12-28', '09:00', '10:00'), ($this->session)('2026-12-28', '19:00', '20:00'), ($this->session)('2027-01-04', '19:00', '20:00'),
        ($this->session)('2026-12-28', '18:00', '19:00'), ($this->session)('2026-12-29', '09:00', '10:00'), ($this->session)('2027-01-11', '19:00', '20:00'),
    ];
    $appointment = ($this->book)($occupied);

    ($this->saveWeekly)([1 => ['08:00', '16:00']] + array_fill_keys(range(2, 7), null))->assertRedirect()->assertSessionHasNoErrors();

    expect(array_map($this->is, [$inside, $evening, $nextEvening, $occupied, $closedDay, $longerDate]))
        ->toBe([UNTOUCHED, CANCELLED, CANCELLED, MARKED, CANCELLED, UNTOUCHED])
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('PK-26: jam mingguan yang menyempit tidak memengaruhi tanggal yang diatur pengecualian', function () {
    BranchOpeningException::factory()->open('07:00', '22:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    [$covered, $next] = [($this->session)('2026-12-28', '15:00', '16:00'), ($this->session)('2027-01-04', '15:00', '16:00')];

    ($this->saveWeekly)([1 => ['07:00', '10:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect([($this->is)($covered), ($this->is)($next)])->toBe([UNTOUCHED, CANCELLED]);
});

// ------------------------------------------------------------------ pengecualian per tanggal

it('PK-26, D-507: menandai satu tanggal tutup membatalkan sesi kosong tanggal itu saja dan menandai yang berpasien', function () {
    [$empty, $occupied, $nextWeek] = [($this->session)('2026-12-28', '09:00', '10:00'), ($this->session)('2026-12-28', '10:00', '11:00'), ($this->session)('2027-01-04', '09:00', '10:00')];
    ($this->book)($occupied);

    $this->actingAs($this->admin)->postJson(($this->exceptionUrl)(), ($this->closed)('2026-12-28'))->assertRedirect()->assertSessionHasNoErrors();

    expect(array_map($this->is, [$empty, $occupied, $nextWeek]))->toBe([CANCELLED, MARKED, UNTOUCHED]);
});

it('PK-26, D-529: menghapus atau memendekkan "buka lebih lama" memproses sesi di jam tambahan yang kini di luar jam buka', function (bool $isDeleted) {
    $exception = BranchOpeningException::factory()->open('07:00', '23:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    [$inside, $empty, $occupied] = [($this->session)('2026-12-28', '20:00', '21:00'), ($this->session)('2026-12-28', '21:30', '22:00'), ($this->session)('2026-12-28', '22:00', '23:00')];
    ($this->book)($occupied);
    $this->actingAs($this->admin);

    $response = $isDeleted ? $this->deleteJson(($this->exceptionUrl)($exception)) : $this->patchJson(($this->exceptionUrl)($exception), ($this->longer)('2026-12-28', '07:00', '21:15'));

    $response->assertRedirect()->assertSessionHasNoErrors();
    expect(array_map($this->is, [$inside, $empty, $occupied]))->toBe([UNTOUCHED, CANCELLED, MARKED]);
})->with(['dihapus' => true, 'dipendekkan' => false]);

it('PK-26, D-529: memindah tanggal pengecualian memproses tanggal lama dan tanggal baru tanpa membuka kembali sesi', function () {
    $exception = BranchOpeningException::factory()->open('07:00', '23:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-28']);
    [$oldDate, $newDate] = [($this->session)('2026-12-28', '22:00', '23:00'), ($this->session)('2027-01-04', '09:00', '10:00')];

    $this->actingAs($this->admin)->patchJson(($this->exceptionUrl)($exception), ($this->closed)('2027-01-04'))->assertRedirect()->assertSessionHasNoErrors();
    expect([($this->is)($oldDate), ($this->is)($newDate)])->toBe([CANCELLED, CANCELLED]);

    $this->deleteJson(($this->exceptionUrl)($exception))->assertRedirect()->assertSessionHasNoErrors();
    expect([($this->is)($oldDate), ($this->is)($newDate)])->toBe([CANCELLED, CANCELLED]);
});

it('PK-26, D-622: pengecualian bertanggal lewat tetap ditolak dan tidak menyentuh sesi', function () {
    $exception = BranchOpeningException::factory()->open('07:00', '23:00')->create(['branch_id' => $this->padang->id, 'date' => '2026-12-20']);
    $session = ($this->session)('2026-12-28', '22:00', '23:00');

    $this->actingAs($this->admin)->deleteJson(($this->exceptionUrl)($exception))->assertUnprocessable()->assertJsonValidationErrors(['date']);

    expect(($this->is)($session))->toBe(UNTOUCHED);
    $this->assertDatabaseCount('activity_log', 0);
});

// ------------------------------------------------------------------ penolakan, urutan kunci, jumlah query

it('PK-26, D-619: pengguna tanpa hak atau isian tidak sah tidak mengubah sesi', function (string $case) {
    $session = ($this->session)('2026-12-28', '15:00', '16:00');
    if ($case === 'isian tidak sah') {
        ($this->saveWeekly)([1 => ['10:00', '07:00']])->assertUnprocessable();
    } else {
        $this->admin = $case === 'dokter' ? $this->sari->user : User::factory()->withCurrentConsent()->adminOf(($this->makeBranch)('Solok Uji'))->create();
        ($this->saveWeekly)([1 => null])->assertStatus($case === 'dokter' ? 403 : 404);
    }

    expect(($this->is)($session))->toBe(UNTOUCHED);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter', 'Admin cabang lain', 'isian tidak sah']);

it('PK-26, D-680: keempat simpanan jam buka mengunci dokter lalu cabang sebelum bacaan biasa mana pun di dalam transaksi', function (string $action) {
    $exception = BranchOpeningException::factory()->open('07:00', '23:00')->create(['branch_id' => $this->padang->id, 'date' => '2027-01-11']);
    $session = ($this->session)('2026-12-28', '15:00', '16:00');
    $this->actingAs($this->admin);
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with($query->sql, 'select')) {
            $reads[] = $query->sql;
        }
    });

    match ($action) {
        'mingguan' => ($this->saveWeekly)([1 => null]),
        'tambah' => $this->postJson(($this->exceptionUrl)(), ($this->closed)('2026-12-28')),
        'ubah' => $this->patchJson(($this->exceptionUrl)($exception), ($this->closed)('2026-12-28')),
        'hapus' => $this->deleteJson(($this->exceptionUrl)($exception)),
    };

    expect($reads[0])->toContain('from `doctors`')->toContain('lock in share mode')
        ->and($reads[1])->toContain('from `branches`')->toContain('for update')
        ->and(($this->is)($session))->toBe($action === 'hapus' ? UNTOUCHED : CANCELLED);
})->with(['mingguan', 'tambah', 'ubah', 'hapus']);

it('PK-26: jumlah bacaan pemicu jam buka tidak bertambah dengan jumlah sesi atau tanggal', function () {
    $reads = function (int $sessions): array {
        foreach (range(0, $sessions - 1) as $week) {
            ($this->session)(CarbonImmutable::parse('2026-12-28')->addWeeks($week)->toDateString(), '15:00', '16:00');
        }
        $counted = [];
        $isRecording = true;
        DB::listen(function (QueryExecuted $query) use (&$counted, &$isRecording): void {
            // Dikecualikan: hanya dua bacaan keberadaan dokter dan cabang milik penulis audit (`ResolveActivityPracticePairs`, `ResolveActivityBranchIds`).
            if ($isRecording && str_starts_with($query->sql, 'select')
                && preg_match('/^select `id` from `(doctors|branches)` where `id` in \([?\d, ]+\)$/', $query->sql) !== 1) {
                // Daftar id ditulis langsung di SQL; yang dibandingkan jumlah dan bentuk query, bukan isi daftarnya.
                $counted[] = preg_replace('/ in \([\d, ]+\)/', ' in (ids)', $query->sql);
            }
        });
        ($this->saveWeekly)([1 => null])->assertRedirect();
        $isRecording = false;
        expect(AppointmentSession::query()->where('state', SessionState::Cancelled)->count())->toBe($sessions);
        AppointmentSession::query()->delete();
        ($this->saveWeekly)([])->assertRedirect();

        return $counted;
    };
    $reads(2); // pemanasan: cache izin

    expect($reads(10))->toBe($reads(2));
});

// ------------------------------------------------------------------ penyebab dibatalkan: penanda dikosongkan (D-670)

it('PK-26, D-670: jam buka salah isi lalu dibetulkan mengosongkan penanda sesi yang kini di dalam jam buka; sesi lain yang masih di luar tetap bertanda', function () {
    [$monday, $tuesday] = [($this->session)('2026-12-28', '15:00', '16:00'), ($this->session)('2026-12-29', '19:00', '20:00')];
    ($this->book)($monday);
    ($this->book)($tuesday);
    // Admin salah mengisi Senin sampai 12.00 (seharusnya 21.00); Selasa memang diperpendek ke 16.00.
    ($this->saveWeekly)([1 => ['07:00', '12:00'], 2 => ['07:00', '16:00']])->assertRedirect()->assertSessionHasNoErrors();
    expect([($this->is)($monday), ($this->is)($tuesday)])->toBe([MARKED, MARKED]);

    ($this->saveWeekly)([2 => ['07:00', '16:00']])->assertRedirect()->assertSessionHasNoErrors();

    // Pengosongan tidak menaikkan queue_version (tetap v0) dan tidak menulis catatan aktivitas sesi.
    expect([($this->is)($monday), ($this->is)($tuesday)])->toBe([UNTOUCHED, MARKED])
        ->and(Activity::query()->where('subject_type', (new AppointmentSession)->getMorphClass())->count())->toBe(0);
});

it('PK-26, D-670: sesi yang sudah bersih dan terkena lagi (jam buka diperpendek lagi) ditandai kembali', function () {
    $session = ($this->session)('2026-12-28', '15:00', '16:00');
    ($this->book)($session);
    ($this->saveWeekly)([1 => ['07:00', '12:00']])->assertRedirect();
    ($this->saveWeekly)([])->assertRedirect();
    expect(($this->is)($session))->toBe(UNTOUCHED);

    ($this->saveWeekly)([1 => ['07:00', '12:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->is)($session))->toBe(MARKED);
});

it('PK-26, D-670: pengecualian jam buka tutup yang dihapus mengosongkan penanda sesi berpasien tanggal itu', function () {
    $session = ($this->session)('2026-12-28', '15:00', '16:00');
    ($this->book)($session);
    $this->actingAs($this->admin)->postJson(($this->exceptionUrl)(), ($this->closed)('2026-12-28'))->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->is)($session))->toBe(MARKED);

    $this->deleteJson(($this->exceptionUrl)(BranchOpeningException::query()->sole()))->assertRedirect()->assertSessionHasNoErrors();

    expect(($this->is)($session))->toBe(UNTOUCHED);
});

it('PK-26, D-670: jam buka yang dilebarkan tidak menyentuh sesi bertanda alasan lain', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60]);
    $session = ($this->session)('2026-12-28', '15:00', '16:00', ['practice_schedule_id' => $schedule->id, 'attention_reason' => 'pattern_changed']);
    ($this->book)($session);
    $this->padang->openingHours()->where('day_of_week', 1)->update(['closes_at' => '12:00']);

    ($this->saveWeekly)([])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('pattern_changed');
});

it('PK-26, D-672: sesi belum digeser bertanda outside_opening_hours yang slot terbit jadwalnya sudah hilang berganti menjadi pattern_changed, bukan hilang dari kartu', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 2, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60]);
    // Sesi Senin 15.00 belum digeser (slot terbitnya 15.00 juga) dan tidak ada di pola Selasa; jam buka Senin dibetulkan sehingga sesi itu kembali di dalam jam buka.
    $session = ($this->session)('2026-12-28', '15:00', '16:00', ['practice_schedule_id' => $schedule->id, 'attention_reason' => 'outside_opening_hours']);
    ($this->book)($session);
    $this->padang->openingHours()->where('day_of_week', 1)->update(['closes_at' => '12:00']);

    ($this->saveWeekly)([])->assertRedirect()->assertSessionHasNoErrors();

    expect($session->refresh()->getRawOriginal('attention_reason'))->toBe('pattern_changed');
});

it('PK-26, D-670, D-672: sesi hasil jadwal yang sudah digeser ke dalam jam buka tidak kembali ke kartu saat jam buka salah isi lalu dibetulkan', function () {
    // Contoh A. Jadwal Senin 17.00-18.00; jam buka Senin diperpendek ke 16.00 sehingga sesi 17.00 berpasien ditandai, lalu petugas menggesernya ke 15.00.
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1, 'start_time' => '17:00:00', 'end_time' => '18:00:00', 'session_duration_minutes' => 60]);
    $session = ($this->session)('2026-12-28', '17:00', '18:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    $reason = fn (): ?string => $session->refresh()->getRawOriginal('attention_reason');
    ($this->saveWeekly)([1 => ['07:00', '16:00']])->assertRedirect()->assertSessionHasNoErrors();
    $afterShortened = $reason();
    $this->actingAs($this->sari->user)->patchJson(route('staff.sessions.update', $session), ['start_time' => '15:00', 'end_time' => '16:00', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    $afterShift = $reason();
    // Admin salah mengisi Senin sampai 12.00, lalu membetulkannya ke 16.00: sesi 15.00 sudah di dalam jam buka dan polanya tidak pernah diubah.
    ($this->saveWeekly)([1 => ['07:00', '12:00']])->assertRedirect()->assertSessionHasNoErrors();
    $afterMistake = $reason();
    ($this->saveWeekly)([1 => ['07:00', '16:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect([$afterShortened, $afterShift, $afterMistake, $reason()])->toBe(['outside_opening_hours', null, 'outside_opening_hours', null]);
});

it('PK-26, D-670, D-672: sesi yang digeser setelah pola jadwal diubah tidak kembali ke kartu sebagai pattern_changed saat jam buka dibetulkan', function () {
    // Contoh B. Pola Senin 09.00 diubah ke Selasa: sesi Senin 09.00 berpasien ditandai pattern_changed; petugas menggesernya ke 15.00.
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'session_duration_minutes' => 60]);
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    $reason = fn (): ?string => $session->refresh()->getRawOriginal('attention_reason');
    $this->actingAs($this->sari->user)->patchJson(route('staff.schedules.update', $schedule), ['day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $afterPattern = $reason();
    $this->actingAs($this->sari->user)->patchJson(route('staff.sessions.update', $session), ['start_time' => '15:00', 'end_time' => '16:00', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    $afterShift = $reason();
    // Jam buka Senin salah diisi sampai 12.00, lalu dibetulkan ke 21.00.
    ($this->saveWeekly)([1 => ['07:00', '12:00']])->assertRedirect()->assertSessionHasNoErrors();
    $afterMistake = $reason();
    ($this->saveWeekly)([])->assertRedirect()->assertSessionHasNoErrors();

    expect([$afterPattern, $afterShift, $afterMistake, $reason()])->toBe(['pattern_changed', null, 'outside_opening_hours', null]);
});

it('PK-26, D-670, D-672: tanggal tutup yang dihapus menilai ulang sesi yang penandanya tertimpa pattern_changed karena slotnya dianggap hilang di tanggal tutup', function () {
    // Contoh C. Admin keliru menutup 28 Desember; sesi 09.00 berpasien ditandai jam buka. Petugas memperpanjang jadwal Senin dari 11.00 ke 12.00.
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '11:00:00', 'session_duration_minutes' => 60]);
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    $reason = fn (): ?string => $session->refresh()->getRawOriginal('attention_reason');
    $this->actingAs($this->admin)->postJson(($this->exceptionUrl)(), ($this->closed)('2026-12-28'))->assertRedirect()->assertSessionHasNoErrors();
    $afterClosed = $reason();
    $this->actingAs($this->sari->user)->patchJson(route('staff.schedules.update', $schedule), ['end_time' => '12:00'])->assertRedirect()->assertSessionHasNoErrors();
    $afterExtended = $reason();

    // Slot 09.00 masih ada di pola dan cabang sudah buka lagi: tidak ada yang perlu dikerjakan.
    $this->actingAs($this->admin)->deleteJson(($this->exceptionUrl)(BranchOpeningException::query()->sole()))->assertRedirect()->assertSessionHasNoErrors();

    expect([$afterClosed, $afterExtended, $reason()])->toBe(['outside_opening_hours', 'pattern_changed', null]);
});

it('PK-26, D-672: sesi yang sudah digeser dan bertanda pattern_changed tetap bertanda saat jam buka berubah tanpa mengenai sesi itu', function () {
    // Sesi Senin 09.00 berpasien digeser ke 15.00; pola kemudian diubah ke Selasa sehingga baris muncul sebagai pattern_changed (penilaian menurut slot asal, D-681).
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'session_duration_minutes' => 60]);
    $session = ($this->session)('2026-12-28', '09:00', '10:00', ['practice_schedule_id' => $schedule->id]);
    ($this->book)($session);
    $reason = fn (): ?string => $session->refresh()->getRawOriginal('attention_reason');
    $this->actingAs($this->sari->user)->patchJson(route('staff.sessions.update', $session), ['start_time' => '15:00', 'end_time' => '16:00', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->sari->user)->patchJson(route('staff.schedules.update', $schedule), ['day_of_week' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $afterPattern = $reason();
    // Jam buka Senin diubah ke 20.00 lalu 21.00; sesi 15.00 tidak terkena dan penandanya bukan urusan jalur jam buka.
    ($this->saveWeekly)([1 => ['07:00', '20:00']])->assertRedirect()->assertSessionHasNoErrors();
    $afterNarrowed = $reason();
    ($this->saveWeekly)([1 => ['07:00', '21:00']])->assertRedirect()->assertSessionHasNoErrors();

    expect([$afterPattern, $afterNarrowed, $reason()])->toBe(['pattern_changed', 'pattern_changed', 'pattern_changed']);
});

it('PK-26, D-670: jumlah bacaan simpanan jam buka tidak bertambah dengan jumlah sesi bertanda yang dikosongkan', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->padang->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '17:00:00', 'session_duration_minutes' => 60]);
    $reads = function (int $sessions) use ($schedule): array {
        $this->padang->openingHours()->where('day_of_week', 1)->update(['closes_at' => '12:00']);
        foreach (range(0, $sessions - 1) as $week) {
            $date = CarbonImmutable::parse('2026-12-28')->addWeeks($week)->toDateString();
            ($this->book)(($this->session)($date, '15:00', '16:00', ['practice_schedule_id' => $schedule->id, 'attention_reason' => 'outside_opening_hours']));
        }
        $counted = [];
        $isRecording = true;
        DB::listen(function (QueryExecuted $query) use (&$counted, &$isRecording): void {
            if ($isRecording && str_starts_with($query->sql, 'select')
                && preg_match('/^select `id` from `(doctors|branches)` where `id` in \([?\d, ]+\)$/', $query->sql) !== 1) {
                $counted[] = preg_replace('/ in \([\d, ]+\)/', ' in (ids)', $query->sql);
            }
        });
        ($this->saveWeekly)([])->assertRedirect();
        $isRecording = false;
        expect(AppointmentSession::query()->whereNotNull('attention_reason')->count())->toBe(0);
        Appointment::query()->delete();
        AppointmentSession::query()->delete();

        return $counted;
    };
    $reads(2); // pemanasan: cache izin

    expect($reads(10))->toBe($reads(2));
});
