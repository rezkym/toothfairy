<?php

use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\SaveSession;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

// PK-24, D-648 (domains/03-schedule-sessions/spec.md §4 "Toleransi pasien terlambat"): form Tambah jadwal dan Buat sesi manual meminta
// toleransi setiap kali dibuat selama toleransi dokter masih kosong; batas dihitung sesudah jadwal/sesi yang disimpan masuk, dalam
// transaksi dan kunci dokter yang sama.

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    $this->schedulePayload = fn (array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 1,
        'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 30, 'default_capacity' => 5,
    ], $changes);
    $this->sessionPayload = fn (array $changes = []) => array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'date' => '2036-11-10', 'start_time' => '08:00', 'end_time' => '10:00', 'capacity' => 5,
    ], $changes);
    $this->actingAs($this->owner);
});

// ------------------------------------------------------------------ Tambah jadwal

it('PK-24, D-648: jadwal pertama tanpa isian toleransi ditolak pada late_after_minutes dan jadwalnya tidak tersimpan', function () {
    $this->postJson(route('staff.schedules.store'), ($this->schedulePayload)())->assertUnprocessable()
        ->assertJsonValidationErrors('late_after_minutes')
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan wajib diisi.');

    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-24, D-648: jadwal pertama dengan toleransi menyimpan jadwal dan toleransi, batasnya termasuk jadwal yang sedang disimpan, audit berurutan', function () {
    $this->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 120])
        ->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(120)->and(PracticeSchedule::query()->count())->toBe(1);
    $audits = Activity::query()->orderBy('id')->get();
    expect($audits->pluck('description')->all())->toBe(['create_practice_schedule', 'update_late_tolerance'])
        ->and($audits[1]->log_name)->toBe('doctor-settings')->and($audits[1]->causer_id)->toBe($this->owner->id)
        ->and($audits[1]->subject_type)->toBe(Doctor::class)->and($audits[1]->subject_id)->toBe($this->doctor->id)
        ->and($audits[1]->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'before' => ['late_after_minutes' => null], 'after' => ['late_after_minutes' => 120],
        ]);
});

it('PK-24, D-648: toleransi di atas batas membatalkan jadwal yang sedang disimpan dan pesan tidak menyebut cabang', function () {
    $this->postJson(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 121])->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');

    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-24, D-648: batas pada jadwal pertama ikut jadwal dan sesi lain dokter itu di cabang lain', function () {
    $other = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $other->id]);
    AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $other->id, 'starts_at' => '2036-11-12 01:00:00', 'ends_at' => '2036-11-12 06:00:00',
    ]); // 300 menit

    $this->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 300])->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(300);
});

it('PK-24, D-648: jadwal pertama yang disimpan nonaktif tidak masuk batas sehingga toleransi ditolak dengan "Buat jadwal praktik dulu"', function () {
    $this->postJson(route('staff.schedules.store'), ($this->schedulePayload)(['is_active' => false]) + ['late_after_minutes' => 30])
        ->assertUnprocessable()->assertJsonPath('errors.late_after_minutes.0', 'Buat jadwal praktik dulu');

    $this->assertDatabaseCount('practice_schedules', 0);
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-24, D-648: dokter yang sudah bertoleransi: isian tidak diminta dan nilai kiriman tidak menimpa, tanpa audit toleransi', function () {
    $this->doctor->update(['late_after_minutes' => 15]);

    $this->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 99])->assertSessionHasNoErrors();
    $this->post(route('staff.schedules.store'), ($this->schedulePayload)(['day_of_week' => 2]))->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(15)->and(PracticeSchedule::query()->count())->toBe(2);
    expect(Activity::query()->where('description', 'update_late_tolerance')->count())->toBe(0);
});

it('PK-24, D-648: diminta pada setiap pembuatan selama toleransi kosong, termasuk dokter lama yang sudah punya jadwal', function () {
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 3]); // data lama

    $this->postJson(route('staff.schedules.store'), ($this->schedulePayload)())->assertUnprocessable()->assertJsonValidationErrors('late_after_minutes');
    $this->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 60])->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(60);
});

it('PK-24, D-648: kosong dibaca dari baris dokter yang terkunci: bila petugas lain lebih dulu mengisinya, nilai kiriman tidak menimpa dan simpanan berhasil', function () {
    $staleDoctor = $this->doctor; // model pemanggil lama: toleransi masih null
    Doctor::query()->whereKey($staleDoctor->id)->update(['late_after_minutes' => 15]);

    $schedule = app(SavePracticeSchedule::class)->handle(null, ($this->schedulePayload)() + ['late_after_minutes' => 99], $this->owner);
    $session = app(SaveSession::class)->handle(null, ($this->sessionPayload)(['date' => '2036-11-11']), $this->owner);

    expect($schedule->exists)->toBeTrue()->and($session->exists)->toBeTrue()
        ->and($this->doctor->refresh()->late_after_minutes)->toBe(15);
    expect(Activity::query()->where('description', 'update_late_tolerance')->count())->toBe(0);
});

it('PK-24, D-648: ubah jadwal tidak meminta dan tidak menulis toleransi walau dokter masih kosong dan nilai dikirim', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);

    $this->patch(route('staff.schedules.update', $schedule), ['default_capacity' => 6, 'late_after_minutes' => 30])->assertSessionHasNoErrors();

    expect($schedule->refresh()->default_capacity)->toBe(6)->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

// ------------------------------------------------------------------ Buat sesi manual

it('PK-24, D-648: sesi manual pertama tanpa isian toleransi ditolak pada late_after_minutes dan sesinya tidak tersimpan', function () {
    $this->postJson(route('staff.sessions.store'), ($this->sessionPayload)())->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan wajib diisi.');

    $this->assertDatabaseCount('appointment_sessions', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('PK-24, D-648: sesi manual dengan toleransi menyimpan keduanya, batas termasuk sesi yang disimpan, audit berurutan', function () {
    $this->post(route('staff.sessions.store'), ($this->sessionPayload)() + ['late_after_minutes' => 120])->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(120);
    $audits = Activity::query()->orderBy('id')->get();
    expect($audits->pluck('description')->all())->toBe(['create_manual_session', 'update_late_tolerance'])
        ->and($audits[1]->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'before' => ['late_after_minutes' => null], 'after' => ['late_after_minutes' => 120],
        ]);
});

it('PK-24, D-648: toleransi di atas lama sesi pertama membatalkan sesi yang sedang disimpan', function () {
    $this->postJson(route('staff.sessions.store'), ($this->sessionPayload)() + ['late_after_minutes' => 121])->assertUnprocessable()
        ->assertJsonPath('errors.late_after_minutes.0', 'Toleransi keterlambatan maksimal 120 menit, sepanjang jam praktik atau sesi terpanjang dokter ini.');

    $this->assertDatabaseCount('appointment_sessions', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-24, D-648: sesi manual yang dibuat Dibatalkan tidak dihitung sehingga toleransi ditolak', function () {
    $this->postJson(route('staff.sessions.store'), ($this->sessionPayload)(['state' => SessionState::Cancelled->value]) + ['late_after_minutes' => 30])
        ->assertUnprocessable()->assertJsonPath('errors.late_after_minutes.0', 'Buat jadwal praktik dulu');

    $this->assertDatabaseCount('appointment_sessions', 0);
});

it('PK-24, D-648: sesi manual untuk dokter bertoleransi: nilai kiriman tidak menimpa dan tidak diminta', function () {
    $this->doctor->update(['late_after_minutes' => 15]);

    $this->post(route('staff.sessions.store'), ($this->sessionPayload)() + ['late_after_minutes' => 99])->assertSessionHasNoErrors();
    $this->post(route('staff.sessions.store'), ($this->sessionPayload)(['date' => '2036-11-11']))->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(15)->and(AppointmentSession::query()->count())->toBe(2);
});

it('PK-24, D-648: ubah sesi tidak meminta dan tidak menulis toleransi', function () {
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);

    $this->patch(route('staff.sessions.update', $session), ['capacity' => 6, 'late_after_minutes' => 30])->assertSessionHasNoErrors();

    expect($session->refresh()->capacity)->toBe(6)->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
});

it('PK-24, D-648: isian toleransi mengikuti batas bawah dan simpan 1–65535 sebelum batas jadwal', function (mixed $value) {
    $this->postJson(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => $value])
        ->assertUnprocessable()->assertJsonValidationErrors('late_after_minutes');

    $this->assertDatabaseCount('practice_schedules', 0);
})->with([0, -1, 65536, 'abc', 1.5]);

it('PK-24, D-648: izin sama dengan sebelumnya: yang boleh membuat jadwal atau sesi juga boleh mengisi toleransi (asisten, admin cabang)', function (string $role) {
    $actor = $role === 'assistant'
        ? User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()
        : User::factory()->adminOf($this->branch)->withCurrentConsent()->create();

    $this->actingAs($actor)->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 60])->assertSessionHasNoErrors();

    expect($this->doctor->refresh()->late_after_minutes)->toBe(60)
        ->and(Activity::query()->where('description', 'update_late_tolerance')->sole()->causer_id)->toBe($actor->id);
})->with(['assistant', 'admin']);

it('PK-24, D-100, D-648: kunci dokter tetap query pertama transaksi pada jadwal dan sesi pertama dengan isian toleransi', function (string $kind) {
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    $kind === 'jadwal'
        ? $this->post(route('staff.schedules.store'), ($this->schedulePayload)() + ['late_after_minutes' => 60])
        : $this->post(route('staff.sessions.store'), ($this->sessionPayload)() + ['late_after_minutes' => 60]);

    expect($reads[0])->toContain('`doctors`')->toContain('for update');
})->with(['jadwal', 'sesi']);
