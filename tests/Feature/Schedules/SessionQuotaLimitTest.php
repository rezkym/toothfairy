<?php

use App\Enums\AssignmentStatus;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;

/*
| Batas maksimal kuota per cabang pada lima isian kuota petugas (PK-29; D-626; domains/03-schedule-sessions/spec.md §4 "Kuota",
| backend.md): sesi manual, ubah sesi, jadwal praktik (buat dan ubah), dan onboarding. Batas = `max_capacity` cabang yang dipilih;
| nilai yang sama dengan nilai tersimpan tetap diterima (sesi dan jadwal lama tidak diubah paksa); pesan memuat batas cabang.
*/

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya
    $this->branchA = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->branchB = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    foreach ([$this->branchA, $this->branchB] as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
    }
    // Cabang A: batas 12 (kuota awal 6). Cabang B tanpa baris: bawaan config (batas 10).
    BranchSessionQuota::factory()->create(['branch_id' => $this->branchA->id, 'initial_capacity' => 6, 'max_capacity' => 12]);
    $this->message = fn (int $max): string => "Kuota maksimal {$max} pasien per sesi di cabang ini.";
    $this->session = fn (Branch $branch, int $capacity): array => [
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10',
        'start_time' => '08:00', 'end_time' => '08:30', 'capacity' => $capacity,
    ];
    $this->schedule = fn (Branch $branch, int $capacity): array => [
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00',
        'session_duration_minutes' => 30, 'default_capacity' => $capacity, 'is_active' => true,
    ];
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
});

it('D-626: pesan baru ada di lang sessions', function () {
    expect(trans('sessions.capacity_above_branch_max', ['max' => 12]))->toBe('Kuota maksimal 12 pasien per sesi di cabang ini.');
});

// ------------------------------------------------------------------ sesi manual

it('D-626: sesi manual menerima kuota sama dengan batas cabang dan menolak batas + 1 dengan pesan memuat batas', function () {
    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), ($this->session)($this->branchA, 13))
        ->assertUnprocessable()->assertJsonPath('errors.capacity.0', ($this->message)(12));
    $this->assertDatabaseCount('appointment_sessions', 0);

    $this->post(route('staff.sessions.store'), ($this->session)($this->branchA, 12))->assertSessionHasNoErrors();
    expect(AppointmentSession::query()->sole()->capacity)->toBe(12);
});

it('D-626: tiap cabang memakai batasnya sendiri; cabang tanpa baris memakai bawaan 10', function () {
    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), ($this->session)($this->branchB, 11))
        ->assertUnprocessable()->assertJsonPath('errors.capacity.0', ($this->message)(10));

    $this->post(route('staff.sessions.store'), ($this->session)($this->branchB, 10))->assertSessionHasNoErrors();
    expect(AppointmentSession::query()->sole()->branch_id)->toBe($this->branchB->id);
});

it('D-626: kuota 0, negatif, pecahan, teks, dan di atas batas teknis kolom tetap ditolak', function (mixed $capacity) {
    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), ($this->session)($this->branchA, 1))->assertSessionHasNoErrors();
    $this->postJson(route('staff.sessions.store'), array_replace(($this->session)($this->branchA, 1), ['capacity' => $capacity, 'start_time' => '09:00', 'end_time' => '09:30']))
        ->assertUnprocessable()->assertJsonValidationErrors('capacity');
})->with([0, -1, 1.5, 65536, 'abc']);

// ------------------------------------------------------------------ ubah sesi

it('D-626: ubah sesi dengan kuota tersimpan di atas batas (15 → 15) tetap diterima saat jam diubah; nilai berubah harus dalam batas', function () {
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'capacity' => 15,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 01:30:00',
    ]);

    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), ['start_time' => '08:05', 'capacity' => 15])->assertSessionHasNoErrors();
    expect($session->refresh()->capacity)->toBe(15);

    $this->patch(route('staff.sessions.update', $session), ['start_time' => '08:10'])->assertSessionHasNoErrors();
    expect($session->refresh()->capacity)->toBe(15);

    $this->patchJson(route('staff.sessions.update', $session), ['capacity' => 14])->assertUnprocessable()
        ->assertJsonPath('errors.capacity.0', ($this->message)(12));
    expect($session->refresh()->capacity)->toBe(15);

    $this->patch(route('staff.sessions.update', $session), ['capacity' => 12])->assertSessionHasNoErrors();
    expect($session->refresh()->capacity)->toBe(12);
});

it('D-626: ubah sesi memakai batas cabang milik sesi itu, bukan cabang lain', function () {
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 01:30:00',
    ]);

    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['capacity' => 11])
        ->assertUnprocessable()->assertJsonPath('errors.capacity.0', ($this->message)(10));
    $this->patch(route('staff.sessions.update', $session), ['capacity' => 10])->assertSessionHasNoErrors();
});

// ------------------------------------------------------------------ jadwal praktik

it('D-626: jadwal baru menerima kuota sama dengan batas cabang dan menolak batas + 1', function () {
    $this->actingAs($this->owner)->postJson(route('staff.schedules.store'), ($this->schedule)($this->branchA, 13))
        ->assertUnprocessable()->assertJsonPath('errors.default_capacity.0', ($this->message)(12));
    $this->assertDatabaseCount('practice_schedules', 0);

    $this->post(route('staff.schedules.store'), ($this->schedule)($this->branchA, 12))->assertSessionHasNoErrors();
    $this->postJson(route('staff.schedules.store'), array_replace(($this->schedule)($this->branchB, 11), ['day_of_week' => 2]))
        ->assertUnprocessable()->assertJsonPath('errors.default_capacity.0', ($this->message)(10));
    expect(PracticeSchedule::query()->sole()->default_capacity)->toBe(12);
});

it('D-626: ubah jadwal: nilai sama dengan tersimpan di atas batas diterima, nilai berubah harus dalam batas', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'default_capacity' => 15]);

    $this->actingAs($this->owner)->patch(route('staff.schedules.update', $schedule), ['default_capacity' => 15, 'end_time' => '11:00'])->assertSessionHasNoErrors();
    expect($schedule->refresh()->default_capacity)->toBe(15);

    $this->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertSessionHasNoErrors();

    $this->patchJson(route('staff.schedules.update', $schedule), ['default_capacity' => 13])->assertUnprocessable()
        ->assertJsonPath('errors.default_capacity.0', ($this->message)(12));
    expect($schedule->refresh()->default_capacity)->toBe(15);

    $this->patch(route('staff.schedules.update', $schedule), ['default_capacity' => 12])->assertSessionHasNoErrors();
    expect($schedule->refresh()->default_capacity)->toBe(12);
});

// ------------------------------------------------------------------ onboarding

describe('onboarding', function () {
    beforeEach(function () {
        $this->assistant = User::factory()->withCurrentConsent()->create();
        $this->doctor = Doctor::factory()->create(['late_after_minutes' => null]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id]);
        $this->assignment = DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'assistant_user_id' => $this->assistant->id,
            'status' => AssignmentStatus::PendingConfiguration,
        ]);
        $this->payload = ['late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true];
        $this->row = fn (int $capacity, array $extra = []): array => [
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 30,
            'default_capacity' => $capacity, ...$extra,
        ];
        $this->actingAs($this->assistant);
    });

    it('D-626: jadwal baru di onboarding memakai batas cabang penugasan', function () {
        $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [($this->row)(13)]])
            ->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.0.default_capacity' => [($this->message)(12)]]);
        $this->assertDatabaseCount('practice_schedules', 0);

        $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [($this->row)(12)]])
            ->assertSessionHasNoErrors();
        expect(PracticeSchedule::query()->sole()->default_capacity)->toBe(12);
    });

    it('D-626: jadwal lama dengan kuota tersimpan di atas batas diterima bila nilainya tidak berubah; nilai berubah harus dalam batas', function () {
        $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'default_capacity' => 15]);

        $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [($this->row)(14, ['id' => $schedule->id])]])
            ->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.0.default_capacity' => [($this->message)(12)]]);
        expect($schedule->refresh()->default_capacity)->toBe(15);

        $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [($this->row)(15, ['id' => $schedule->id])]])
            ->assertSessionHasNoErrors();
        expect($schedule->refresh()->default_capacity)->toBe(15);
    });

    it('D-626: id jadwal berupa larik atau teks non-angka ditolak 422 pada id barisnya, bukan galat server; baris ber-galat id tidak dihitung kuotanya', function (mixed $id) {
        $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'default_capacity' => 15]);
        $before = $schedule->refresh()->getRawOriginal();

        $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [($this->row)(13, ['id' => $id])]])
            ->assertUnprocessable()->assertJsonValidationErrors('practice_schedules.0.id')->assertJsonMissingValidationErrors('practice_schedules.0.default_capacity');

        expect($schedule->refresh()->getRawOriginal())->toBe($before);
        $this->assertDatabaseCount('activity_log', 0);
    })->with([
        'larik' => [[1]], 'larik kosong' => [[]], 'larik bersarang' => [[['id' => 1]]], 'teks non-angka' => ['abc'], 'pecahan' => [1.5],
    ]);

    it('D-626: baris kedua yang salah dilaporkan pada indeksnya sendiri', function () {
        $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + ['practice_schedules' => [
            ($this->row)(5), ($this->row)(13, ['day_of_week' => 2]),
        ]])->assertUnprocessable()->assertJsonPath('errors', ['practice_schedules.1.default_capacity' => [($this->message)(12)]]);
    });
});

// ------------------------------------------------------------------ nilai bukan angka pada tiga isian lain

it('D-626: kuota berupa larik atau teks di sesi manual, ubah sesi, dan jadwal praktik ditolak 422 tanpa galat server', function (mixed $capacity) {
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 01:30:00',
    ]);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'default_capacity' => 5]);

    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), array_replace(($this->session)($this->branchA, 1), ['capacity' => $capacity]))
        ->assertUnprocessable()->assertJsonValidationErrors('capacity');
    $this->patchJson(route('staff.sessions.update', $session), ['capacity' => $capacity])->assertUnprocessable()->assertJsonValidationErrors('capacity');
    $this->postJson(route('staff.schedules.store'), array_replace(($this->schedule)($this->branchA, 1), ['default_capacity' => $capacity]))
        ->assertUnprocessable()->assertJsonValidationErrors('default_capacity');
    $this->patchJson(route('staff.schedules.update', $schedule), ['default_capacity' => $capacity])->assertUnprocessable()->assertJsonValidationErrors('default_capacity');

    expect($session->refresh()->capacity)->toBe(5)->and($schedule->refresh()->default_capacity)->toBe(5);
})->with(['larik' => [[5]], 'teks' => ['abc'], 'pecahan' => [1.5]]);
