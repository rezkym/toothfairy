<?php

use App\Actions\Queue\SaveSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\SessionDelayHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Memasang dan mengubah jadwal mundur satu sesi (domains/03-schedule-sessions/spec.md §Jadwal mundur, §Jam praktik hari itu;
| domains/03-schedule-sessions/data.md §1, §3; domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan; domains/05-queue/backend.md §7).
| Rabu 16 Desember 2026, cabang WIB; sesi drg. Sari 09.00–12.00 hasil jadwal 09.00–12.00, dipasang Asisten Rina pukul 09.20.
*/

const DELAY_MINUTES_MESSAGE = 'Jadwal mundur diisi dengan bilangan bulat, sedikitnya 1 menit.';
const DELAY_OUTSIDE_DAY_MESSAGE = 'Jadwal mundur hanya dapat dipasang pada hari sesi.';
const DELAY_NO_PATIENT_MESSAGE = 'Belum ada pasien di sesi ini.';

beforeEach(function () {
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, 'Asia/Jakarta')->utc());
    ($this->at)('2026-12-16 09:20');
    $owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Sari']);
    $this->doctor = $owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Sari']);
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->actor = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Rina']);
    $schedule = PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 3,
        'start_time' => '09:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 180,
    ]);
    $this->makeSession = fn (string $start, string $end, array $attributes = []): AppointmentSession => AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 3,
        'starts_at' => CarbonImmutable::parse($start, 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse($end, 'Asia/Jakarta')->utc(),
        ...$attributes,
    ]);
    $this->session = ($this->makeSession)('2026-12-16 09:00', '2026-12-16 12:00', ['practice_schedule_id' => $schedule->id]);
    $this->addPatient = function (AppointmentStatus $status, ?AppointmentSession $session = null): Appointment {
        $session ??= $this->session;
        $number = (int) $session->appointments()->max('queue_number') + 1;

        return Appointment::factory()->registered()->create([
            'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ]);
    };
    $this->input = fn (array $overrides = []): array => [
        'minutes' => 40, 'reason' => SessionDelayReason::DoctorLate, 'note' => null, 'apply_to_following' => false, ...$overrides,
    ];
    $this->save = fn (array $overrides = [], ?AppointmentSession $session = null) => app(SaveSessionDelay::class)
        ->handle($session ?? $this->session, ($this->input)($overrides), $this->actor);
    $this->expectRejected = function (string $field, string $message, array $overrides = [], ?AppointmentSession $session = null): void {
        $session ??= $this->session;
        $before = $session->refresh()->getRawOriginal();
        try {
            ($this->save)($overrides, $session);
            $this->fail('Jadwal mundur harus ditolak.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([$field => [$message]]);
        }
        expect($session->refresh()->getRawOriginal())->toBe($before);
        $this->assertDatabaseCount('session_delay_histories', 0);
    };
    $this->put = fn (array $payload) => $this->actingAs($this->actor)
        ->putJson(route('staff.queue.delay.update', $this->session), $payload);
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: memasang 40 menit menyimpan penanda, satu baris riwayat set, dan menaikkan versi tepat satu', function () {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->save)(['apply_to_following' => false]);

    $session = $this->session->refresh();
    expect($session->delay_minutes)->toBe(40)->and($session->delay_reason)->toBe(SessionDelayReason::DoctorLate)
        ->and($session->delay_note)->toBeNull()->and($session->delay_set_by_user_id)->toBe($this->actor->id)
        ->and($session->delay_set_at->toISOString())->toBe(now('UTC')->toISOString())->and($session->queue_version)->toBe(4);
    $history = SessionDelayHistory::query()->sole();
    expect($history->only(['appointment_session_id', 'old_minutes', 'new_minutes', 'note', 'actor_user_id', 'applied_to_following_sessions']))->toBe([
        'appointment_session_id' => $this->session->id, 'old_minutes' => null, 'new_minutes' => 40, 'note' => null,
        'actor_user_id' => $this->actor->id, 'applied_to_following_sessions' => false,
    ])->and($history->action->value)->toBe('set')->and($history->reason)->toBe(SessionDelayReason::DoctorLate)
        ->and($history->created_at->toISOString())->toBe(now('UTC')->toISOString());
});

it('domains/03-schedule-sessions/spec.md §Jam praktik hari itu: 180 menit diterima dan 181 menit ditolak dengan pesan batas', function () {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->expectRejected)('minutes', 'Jadwal mundur maksimal 180 menit, sepanjang jam praktik hari itu.', ['minutes' => 181]);
    ($this->save)(['minutes' => 180]);

    expect($this->session->refresh()->delay_minutes)->toBe(180);
});

it('domains/05-queue/backend.md §7: menit kosong, nol, negatif, atau desimal ditolak dengan pesan bilangan bulat', function (mixed $minutes) {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->put)(['minutes' => $minutes, 'reason' => 'doctor_late'])->assertUnprocessable()
        ->assertJsonValidationErrors(['minutes' => DELAY_MINUTES_MESSAGE]);
    expect($this->session->refresh()->delay_minutes)->toBeNull();
})->with(['nol' => 0, 'negatif' => -1, 'desimal titik' => 1.5, 'desimal koma' => '1,5', 'kosong' => '', 'null' => null]);

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: tiap alasan diterima dan disimpan', function (string $reason, string $label) {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->put)(['minutes' => 15, 'reason' => $reason, 'note' => $reason === 'other' ? 'Listrik padam' : null])->assertRedirect();

    expect($this->session->refresh()->delay_reason->value)->toBe($reason)->and($this->session->delay_reason->label())->toBe($label);
})->with([
    ['doctor_late', 'Dokter terlambat datang'],
    ['previous_patient_long', 'Pasien sebelumnya lama'],
    ['other', 'Lainnya'],
]);

it('domains/05-queue/backend.md §7: alasan kosong atau di luar pilihan ditolak', function (mixed $reason) {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->put)(['minutes' => 15, 'reason' => $reason])->assertUnprocessable()
        ->assertJsonValidationErrors(['reason' => 'Pilih alasan jadwal mundur.']);
})->with(['kosong' => '', 'tidak dikenal' => 'hujan']);

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: Lainnya tanpa catatan atau hanya spasi ditolak', function (?string $note) {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->put)(['minutes' => 15, 'reason' => 'other', 'note' => $note])->assertUnprocessable()
        ->assertJsonValidationErrors(['note' => 'Catatan wajib diisi bila alasannya Lainnya.']);
    $this->assertDatabaseCount('session_delay_histories', 0);
})->with(['null' => null, 'kosong' => '', 'spasi' => '   ']);

it('domains/03-schedule-sessions/data.md §1: catatan disimpan untuk Lainnya dan dibuang untuk alasan lain', function () {
    ($this->addPatient)(AppointmentStatus::Registered);

    ($this->put)(['minutes' => 15, 'reason' => 'other', 'note' => '  Listrik padam  '])->assertRedirect();
    expect($this->session->refresh()->delay_note)->toBe('Listrik padam');

    ($this->put)(['minutes' => 15, 'reason' => 'doctor_late', 'note' => 'Catatan tidak dipakai'])->assertRedirect();
    expect($this->session->refresh()->delay_note)->toBeNull()
        ->and(SessionDelayHistory::query()->orderBy('id')->pluck('note')->all())->toBe(['Listrik padam', null]);
});

it('domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan: sesi besok dan sesi kemarin ditolak', function (string $start, string $end) {
    $session = ($this->makeSession)($start, $end);
    ($this->addPatient)(AppointmentStatus::Registered, $session);

    ($this->expectRejected)('status', DELAY_OUTSIDE_DAY_MESSAGE, [], $session);
})->with([
    'besok' => ['2026-12-17 09:00', '2026-12-17 10:00'],
    'kemarin' => ['2026-12-15 09:00', '2026-12-15 10:00'],
]);

it('domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan: sesi lintas tengah malam 22.00–01.00 diterima pukul 00.30', function () {
    $session = ($this->makeSession)('2026-12-16 22:00', '2026-12-17 01:00');
    ($this->addPatient)(AppointmentStatus::Waiting, $session);
    ($this->at)('2026-12-17 00:30');

    ($this->save)(['minutes' => 30], $session);

    expect($session->refresh()->delay_minutes)->toBe(30);
});

it('domains/05-queue/backend.md §7: sesi Dibatalkan ditolak dengan pesan sesi batal', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    $this->session->forceFill(['state' => SessionState::Cancelled])->save();

    ($this->expectRejected)('status', 'Sesi ini sudah dibatalkan. Aksi antrean tidak bisa dilakukan.');
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: tanpa pasien yang belum dilayani ditolak', function (array $statuses) {
    foreach ($statuses as $status) {
        Appointment::factory()->for($this->session, 'session')->create(['status' => $status]);
    }

    ($this->expectRejected)('status', DELAY_NO_PATIENT_MESSAGE);
})->with([
    'tanpa pasien' => [[]],
    'hanya Menunggu Persetujuan' => [[AppointmentStatus::PendingApproval]],
    'hanya Selesai dan Tidak Hadir' => [[AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::Cancelled, AppointmentStatus::Rejected]],
]);

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: satu pasien dari tiap empat status belum dilayani sudah cukup', function (AppointmentStatus $status) {
    Appointment::factory()->for($this->session, 'session')->create(['status' => AppointmentStatus::Completed]);
    ($this->addPatient)($status);

    ($this->save)();

    expect($this->session->refresh()->delay_minutes)->toBe(40);
})->with([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting, AppointmentStatus::InService]);

it('domains/05-queue/spec.md §Lewat jam praktik: sesi Ditutup dan sesi yang ends_at-nya lewat pada hari sesi tetap diterima', function () {
    ($this->addPatient)(AppointmentStatus::Waiting);
    $this->session->forceFill(['state' => SessionState::Closed])->save();
    ($this->at)('2026-12-16 13:00');

    ($this->save)(['minutes' => 20]);

    expect($this->session->refresh()->delay_minutes)->toBe(20);
});

it('domains/03-schedule-sessions/data.md §1: mengubah menit menulis riwayat changed dengan old_minutes, pelaku dan jam simpanan terakhir', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    ($this->save)();
    $other = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Dewi']);
    ($this->at)('2026-12-16 10:00');

    app(SaveSessionDelay::class)->handle($this->session, ($this->input)(['minutes' => 60, 'reason' => SessionDelayReason::PreviousPatientLong]), $other);

    $session = $this->session->refresh();
    expect($session->delay_minutes)->toBe(60)->and($session->delay_reason)->toBe(SessionDelayReason::PreviousPatientLong)
        ->and($session->delay_set_by_user_id)->toBe($other->id)->and($session->delay_set_at->toISOString())->toBe(now('UTC')->toISOString())
        ->and($session->queue_version)->toBe(5);
    $last = SessionDelayHistory::query()->orderByDesc('id')->first();
    expect($last->action->value)->toBe('changed')->and($last->old_minutes)->toBe(40)->and($last->new_minutes)->toBe(60)
        ->and($last->actor_user_id)->toBe($other->id);
});

it('D-706: menyimpan isi yang sama persis dengan tanda aktif tidak menulis kolom, riwayat, maupun versi', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    ($this->put)(['minutes' => 15, 'reason' => 'other', 'note' => 'Listrik padam'])->assertRedirect();
    $before = $this->session->refresh()->getRawOriginal();
    ($this->at)('2026-12-16 09:40');

    ($this->put)(['minutes' => 15, 'reason' => 'other', 'note' => 'Listrik padam'])->assertRedirect();

    expect($this->session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('session_delay_histories', 1);
});

it('domains/03-schedule-sessions/spec.md §Jadwal mundur: status, nomor, urutan, jam, kuota, dan state sesi tidak berubah', function () {
    $rows = collect([AppointmentStatus::Registered, AppointmentStatus::Waiting, AppointmentStatus::Late])->map(fn ($status) => ($this->addPatient)($status));
    $appointmentsBefore = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $sessionBefore = $this->session->refresh()->only(['starts_at', 'ends_at', 'capacity', 'state', 'current_appointment_id', 'attention_reason', 'actual_started_at']);

    ($this->save)();

    expect(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($appointmentsBefore)
        ->and($this->session->refresh()->only(['starts_at', 'ends_at', 'capacity', 'state', 'current_appointment_id', 'attention_reason', 'actual_started_at']))->toEqual($sessionBefore)
        ->and($rows)->toHaveCount(3);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('domains/03-schedule-sessions/data.md §3: kegagalan di tengah simpanan membatalkan semua perubahan', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    $evening = ($this->makeSession)('2026-12-16 16:00', '2026-12-16 19:00');
    ($this->addPatient)(AppointmentStatus::Registered, $evening);
    $inserts = 0;
    DB::listen(function (QueryExecuted $query) use (&$inserts): void {
        if (str_starts_with($query->sql, 'insert into `session_delay_histories`') && ++$inserts === 2) {
            throw new RuntimeException('Gagal di tengah');
        }
    });

    expect(fn () => ($this->save)(['apply_to_following' => true]))->toThrow(RuntimeException::class, 'Gagal di tengah');

    expect($this->session->refresh()->delay_minutes)->toBeNull()->and($this->session->queue_version)->toBe(3)
        ->and($evening->refresh()->delay_minutes)->toBeNull()->and($evening->queue_version)->toBe(3);
    $this->assertDatabaseCount('session_delay_histories', 0);
});

it('domains/03-schedule-sessions/data.md §3: baris dokter dikunci bersama lebih dulu, lalu semua sesi dalam satu SELECT FOR UPDATE urut id', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    $evening = ($this->makeSession)('2026-12-16 16:00', '2026-12-16 19:00');
    ($this->addPatient)(AppointmentStatus::Registered, $evening);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    ($this->save)(['apply_to_following' => true]);

    $doctorLock = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from `doctors`') && str_contains($sql, 'lock in share mode'));
    $sessionLocks = collect($queries)->filter(fn (string $sql): bool => str_contains($sql, 'from `appointment_sessions`') && str_ends_with($sql, 'for update'));
    expect($doctorLock)->toBeInt()->and($sessionLocks)->toHaveCount(1)
        ->and($sessionLocks->keys()->first())->toBe($doctorLock + 1)
        ->and($sessionLocks->first())->toContain('order by `id` asc');
    expect(collect($queries)->take($doctorLock)->filter(fn (string $sql): bool => str_contains($sql, 'from `appointments`')))->toHaveCount(0);
});

it('domains/05-queue/backend.md §7: rute PUT bernama, redirect kembali, dan toast simpan', function () {
    ($this->addPatient)(AppointmentStatus::Registered);
    $queueUrl = '/staff/queue?session_id='.$this->session->id;
    expect(route('staff.queue.delay.update', $this->session, false))->toBe('/staff/queue/'.$this->session->id.'/delay');

    $this->actingAs($this->actor)->from($queueUrl)
        ->put(route('staff.queue.delay.update', $this->session), ['minutes' => 40, 'reason' => 'doctor_late', 'apply_to_following' => false])
        ->assertRedirect($queueUrl)->assertSessionHasNoErrors();

    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Jadwal mundur disimpan.']));
});
