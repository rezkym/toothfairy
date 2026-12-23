<?php

use App\Actions\Schedules\CreateManualSession;
use App\Actions\Schedules\UpdateSession;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2036, 11, 9)->startOfDay());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Buat sesi manual tidak memintanya
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    $this->attributes = [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'date' => '2036-11-10', 'start_time' => '08:00', 'end_time' => '08:30', 'capacity' => 5,
    ];
    $this->sessionAttributes = [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 01:30:00',
    ];
});

it('TC-15, SCHED-04/06/07, D-100: membuat sesi manual dengan whitelist UTC dan audit atomik', function (string $actorType) {
    $actor = match ($actorType) {
        'assistant' => User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        default => $this->owner,
    };
    $this->actingAs($actor)->post(route('staff.sessions.store'), $this->attributes + [
        'practice_schedule_id' => 999, 'queue_version' => 99, 'current_appointment_id' => 999,
        'starts_at' => '2000-01-01', 'ends_at' => '2000-01-01', 'id' => 999,
    ])->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();
    $session = AppointmentSession::query()->sole();
    expect($session->practice_schedule_id)->toBeNull()->and($session->current_appointment_id)->toBeNull()
        ->and($session->queue_version)->toBe(0)->and($session->capacity)->toBe(5)->and($session->state)->toBe(SessionState::Open)
        ->and($session->starts_at->toISOString())->toBe('2036-11-10T01:00:00.000000Z')
        ->and($session->ends_at->toISOString())->toBe('2036-11-10T01:30:00.000000Z');
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('schedules')->and($audit->description)->toBe('create_manual_session')
        ->and($audit->subject_type)->toBe(AppointmentSession::class)->and($audit->subject_id)->toBe($session->id)
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($actor->id)
        ->and($audit->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'before' => null,
            'after' => [
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'practice_schedule_id' => null,
                'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T01:30:00.000000Z', 'capacity' => 5, 'state' => 'open',
            ],
        ]);
    $this->get(route('staff.sessions.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Sesi manual berhasil ditambahkan.',
    ]));
})->with(['doctor', 'assistant', 'superadmin']);

it('TC-15, SCHED-06, D-100: PATCH parsial sesi otomatis mempertahankan sumber pointer dan pasangan serta menaikkan versi sekali', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $session = AppointmentSession::factory()->create($this->sessionAttributes + ['practice_schedule_id' => $schedule->id, 'queue_version' => 4]);
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), [
        'start_time' => '08:05', 'capacity' => 8, 'state' => 'closed', 'whatsapp_send' => false,
        'doctor_id' => 999, 'branch_id' => 999, 'practice_schedule_id' => null, 'current_appointment_id' => 999, 'queue_version' => 90,
    ])->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();
    expect($session->refresh()->starts_at->toISOString())->toBe('2036-11-10T01:05:00.000000Z')
        ->and($session->ends_at->toISOString())->toBe('2036-11-10T01:30:00.000000Z')
        ->and($session->doctor_id)->toBe($this->doctor->id)->and($session->branch_id)->toBe($this->branch->id)
        ->and($session->practice_schedule_id)->toBe($schedule->id)->and($session->current_appointment_id)->toBeNull()
        ->and($session->capacity)->toBe(8)->and($session->state)->toBe(SessionState::Closed)->and($session->queue_version)->toBe(5);
    $audit = Activity::query()->sole();
    $before = [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'practice_schedule_id' => $schedule->id,
        'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T01:30:00.000000Z', 'capacity' => 5, 'state' => 'open',
    ];
    expect($audit->description)->toBe('update_session')->and($audit->causer_id)->toBe($this->owner->id)
        ->and($audit->subject_id)->toBe($session->id)->and($audit->properties->all())->toEqual([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'before' => $before,
            'after' => array_replace($before, ['starts_at' => '2036-11-10T01:05:00.000000Z', 'capacity' => 8, 'state' => 'closed']),
        ]);
    $this->get(route('staff.sessions.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Sesi berhasil diperbarui.',
    ]));
});

it('D-100: perubahan tanggal atau satu jam memakai tanggal lokal cabang dan nilai tersimpan', function () {
    $this->branch->update(['timezone' => 'Asia/Jayapura']);
    $session = AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => '2036-11-09 15:30:00', 'ends_at' => '2036-11-09 16:00:00']));
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), ['date' => '2036-11-11'])->assertSessionHasNoErrors();
    expect($session->refresh()->starts_at->toISOString())->toBe('2036-11-10T15:30:00.000000Z')
        ->and($session->ends_at->toISOString())->toBe('2036-11-10T16:00:00.000000Z');
    $this->patchJson(route('staff.sessions.update', $session), ['end_time' => '00:15'])->assertUnprocessable()
        ->assertJsonValidationErrors(['end_time' => 'Jam selesai harus setelah jam mulai.']);
    $this->patch(route('staff.sessions.update', $session), ['end_time' => '01:30'])->assertSessionHasNoErrors();
    expect($session->refresh()->ends_at->toISOString())->toBe('2036-11-10T16:30:00.000000Z')->and($session->queue_version)->toBe(2);
});

it('SCHED-10, D-100: bentrok sebagian penuh dan lintas cabang ditolak sedangkan batas bersebelahan diizinkan', function (string $start, string $end, bool $conflicts, bool $isUpdate, bool $otherBranch) {
    $branch = $otherBranch ? Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']) : $this->branch;
    AppointmentSession::factory()->create($this->sessionAttributes + ['state' => SessionState::Closed]);
    DoctorBranch::query()->firstOrCreate(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id], ['is_active' => true]);
    $attributes = array_replace($this->attributes, ['branch_id' => $branch->id, 'start_time' => $start, 'end_time' => $end]);
    $target = $isUpdate ? AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['branch_id' => $branch->id, 'starts_at' => '2036-11-10 04:00:00', 'ends_at' => '2036-11-10 04:30:00'])) : null;
    $before = $target?->refresh()->getRawOriginal();
    $response = $isUpdate
        ? $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $target), $attributes)
        : $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), $attributes);
    if ($conflicts) {
        $response->assertUnprocessable()->assertJsonValidationErrors('start_time');
        expect($response->json('errors.start_time.0'))->toBe('Jam sesi bertumpang tindih dengan sesi lain dokter ini. Silakan pilih jam lain.');
        if ($target !== null) {
            expect($target->refresh()->getRawOriginal())->toBe($before);
        }
        $this->assertDatabaseCount('activity_log', 0);
    } else {
        $response->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();
    }
})->with([
    ['07:45', '08:15', true], ['08:15', '08:45', true], ['08:05', '08:25', true], ['07:45', '08:45', true],
    ['07:30', '08:00', false], ['08:30', '09:00', false],
])->with([false, true])->with([false, true]);

it('SCHED-10, D-100: dokter berbeda atau sesi cancelled tidak menghalangi interval baru', function (bool $differentDoctor, string $candidateState) {
    AppointmentSession::factory()->create(array_replace($this->sessionAttributes, [
        'doctor_id' => $differentDoctor ? Doctor::factory()->create()->id : $this->doctor->id,
        'state' => $differentDoctor ? SessionState::Open : SessionState::Cancelled,
    ]));
    $this->actingAs($this->owner)->post(route('staff.sessions.store'), array_replace($this->attributes, ['start_time' => '08:10', 'state' => $candidateState]))
        ->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();
})->with([false, true])->with(['open', 'cancelled']);

it('SCHED-10, D-100, D-644: jam mulai yang sama ditolak pada sesi Dibuka dan Ditutup, diterima pada sesi Dibatalkan, dan mengabaikan diri sendiri', function (SessionState $state, bool $isUpdate) {
    AppointmentSession::factory()->create($this->sessionAttributes + ['state' => $state]);
    $target = AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 03:30:00']));
    $response = $isUpdate ? $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $target), $this->attributes)
        : $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), $this->attributes);
    $isAccepted = $state === SessionState::Cancelled;
    $isAccepted ? $response->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors()
        : $response->assertUnprocessable()->assertJsonValidationErrors(['start_time' => 'Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.']);
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $target), ['capacity' => 8])->assertSessionHasNoErrors();
    expect($target->refresh()->queue_version)->toBe($isAccepted && $isUpdate ? 2 : 1);
})->with(SessionState::cases())->with([false, true]);

it('D-100: pembukaan kembali memeriksa bentrok tetapi kuota pada bentrok lama tetap dapat diubah', function () {
    AppointmentSession::factory()->create($this->sessionAttributes);
    $session = AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => '2036-11-10 01:10:00', 'state' => SessionState::Cancelled]));
    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['state' => 'open'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
    $session->update(['state' => SessionState::Open]);
    $this->patch(route('staff.sessions.update', $session), ['capacity' => 8])->assertSessionHasNoErrors();
    expect($session->refresh()->capacity)->toBe(8);
});

it('D-100: sesi cancelled baru tidak dihitung bentrok dengan sesi open', function () {
    AppointmentSession::factory()->create($this->sessionAttributes);
    $this->actingAs($this->owner)->post(route('staff.sessions.store'), array_replace($this->attributes, ['start_time' => '08:10', 'state' => 'cancelled']))->assertSessionHasNoErrors();
});

// D-639: Tidak Hadir melepas kuota, sehingga pemakai kuota enam.
it('TC-16, SCHED-07/08/09, D-100, D-639: kapasitas aktual dan sisa mengikuti perubahan serta enam status pemakai kuota tanpa Tidak Hadir', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes + ['capacity' => 10]);
    foreach (AppointmentStatus::cases() as $status) {
        Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    }
    BranchSessionQuota::query()->where('branch_id', $this->branch->id)->update(['max_capacity' => 12]);
    $before = Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['capacity' => 5])->assertUnprocessable()
        ->assertJsonValidationErrors(['capacity' => 'Kuota tidak boleh kurang dari 6 pendaftar yang memakai kuota.']);
    foreach ([6, 12] as $capacity) {
        $this->patch(route('staff.sessions.update', $session), ['capacity' => $capacity])->assertSessionHasNoErrors();
        $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.capacity', $capacity)->where('sessions.data.0.filled_capacity', 6)->where('sessions.data.0.remaining_capacity', $capacity - 6));
    }
    expect($session->refresh()->queue_version)->toBe(2)
        ->and(Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all())->toBe($before);
});

it('TC-16, D-100: kapasitas 5 dapat turun menjadi 1 dan naik memakai jumlah pendaftar aktual', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    Appointment::factory()->create(['appointment_session_id' => $session->id]);
    foreach ([1, 8] as $capacity) {
        $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), ['capacity' => $capacity])->assertSessionHasNoErrors();
        $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.capacity', $capacity)->where('sessions.data.0.remaining_capacity', $capacity - 1));
    }
});

it('SCHED-12, D-103, PK-27: mencatat daftar pendaftar terdampak saat waktu atau state berubah tanpa memindah pasien; hanya pembatalan sesi yang mengubah pendaftarannya', function (array $changes, bool $isCancelled) {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $before = $appointment->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), [...$changes, 'whatsapp_send' => false])
        ->assertRedirect(route('staff.sessions.index'))->assertSessionHasNoErrors();
    expect($session->refresh()->queue_version)->toBe(1);
    $isCancelled
        ? expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)->and($appointment->appointment_session_id)->toBe($session->id)
        : expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointments', 1);
    expect(Activity::query()->where('description', 'update_session')->sole()->properties->get('affected_appointment_ids'))->toBe([$appointment->id]);
})->with([
    [['start_time' => '08:05'], false], [['end_time' => '09:00'], false], [['date' => '2036-11-11'], false],
    [['state' => 'cancelled'], true], [['state' => 'closed'], false],
]);

it('SCHED-12, D-100: rejected dan cancelled tidak memblokir perubahan jam, status sesi dan pointer pasien tetap', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled] as $status) {
        Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    }
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), ['start_time' => '08:05', 'state' => 'cancelled'])->assertSessionHasNoErrors();
    expect($session->refresh()->queue_version)->toBe(1);
    $this->assertDatabaseCount('appointments', 2);
});

it('D-100: semua transisi state sesi mendatang kosong sah dan menaikkan versi', function (string $from, string $to) {
    $session = AppointmentSession::factory()->create($this->sessionAttributes + ['state' => $from]);
    $this->actingAs($this->owner)->patch(route('staff.sessions.update', $session), ['state' => $to])->assertSessionHasNoErrors();
    expect($session->refresh()->state->value)->toBe($to)->and($session->queue_version)->toBe(1);
})->with([['open', 'closed'], ['open', 'cancelled'], ['closed', 'open'], ['closed', 'cancelled'], ['cancelled', 'open'], ['cancelled', 'closed']]);

it('D-100: sesi berjalan hanya dapat mengubah kuota dan open closed dengan pointer tetap', function () {
    $session = AppointmentSession::factory()->running()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $appointment = Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::InService]);
    $session->update(['current_appointment_id' => $appointment->id]);
    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), ['end_time' => '08:00'])->assertUnprocessable()->assertJsonValidationErrors('start_time');
    $this->patchJson(route('staff.sessions.update', $session), ['state' => 'cancelled'])->assertUnprocessable()->assertJsonValidationErrors('state');
    foreach (['closed', 'open'] as $state) {
        $this->patch(route('staff.sessions.update', $session), ['capacity' => 8, 'state' => $state, 'current_appointment_id' => null])->assertSessionHasNoErrors();
    }
    expect($session->refresh()->current_appointment_id)->toBe($appointment->id)->and($session->queue_version)->toBe(2);
});

it('D-100: sesi selesai termasuk tepat ends_at menolak semua perubahan', function (array $changes) {
    $session = AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => now()->subMinutes(30), 'ends_at' => now()]));
    $before = $session->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), $changes)->assertUnprocessable()
        ->assertJsonValidationErrors(['state' => 'Sesi yang sudah selesai tidak dapat diubah.']);
    expect($session->refresh()->getRawOriginal())->toBe($before);
})->with([[['capacity' => 8]], [['state' => 'closed']], [['date' => '2036-11-11']]]);

it('D-100: pembuatan dan pemindahan sesi harus dimulai setelah sekarang', function (string $start) {
    $attributes = array_replace($this->attributes, ['date' => '2036-11-09', 'start_time' => $start, 'end_time' => '08:00']);
    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), $attributes)->assertUnprocessable()
        ->assertJsonValidationErrors(['start_time' => 'Sesi harus dimulai di masa depan.']);
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $this->patchJson(route('staff.sessions.update', $session), $attributes)->assertUnprocessable()->assertJsonValidationErrors('start_time');
})->with(['06:59', '07:00']);

it('D-100: nilai sama tidak menulis audit timestamp maupun versi dan model lama memakai data terbaru', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes + ['queue_version' => 4]);
    $before = $session->refresh()->getRawOriginal();
    $this->travel(1)->minutes();
    app(UpdateSession::class)->handle($session, $this->attributes + ['state' => 'open'], $this->owner);
    expect($session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    AppointmentSession::query()->whereKey($session->id)->update(['queue_version' => 12, 'capacity' => 9, 'ends_at' => '2036-11-10 02:00:00']);
    app(UpdateSession::class)->handle($session, ['state' => 'closed'], $this->owner);
    expect($session->refresh()->queue_version)->toBe(13)->and($session->capacity)->toBe(9)
        ->and($session->ends_at->toISOString())->toBe('2036-11-10T02:00:00.000000Z');
    expect(Activity::query()->sole()->properties->get('before')['capacity'])->toBe(9);
});

it('D-100: FormRequest menolak input tidak sah pada buat dan PATCH tanpa perubahan data', function (string $field, mixed $value, bool $isUpdate) {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $before = $session->refresh()->getRawOriginal();
    $attributes = array_replace($this->attributes, [$field => $value]);
    $response = $isUpdate ? $this->actingAs($this->owner)->patchJson(route('staff.sessions.update', $session), $attributes)
        : $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), $attributes);
    $response->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    ['capacity', 0], ['capacity', -1], ['capacity', 65536], ['capacity', 1.5], ['capacity', null],
    ['date', '2036-02-30'], ['date', '10/11/2036'], ['date', null],
    ['start_time', '25:00'], ['start_time', '08:00:00'], ['start_time', null],
    ['end_time', '08:00'], ['end_time', '07:59'], ['end_time', null], ['state', 'running'], ['state', null],
])->with([false, true]);

it('D-100, D-626: field wajib saat membuat dan kuota sama dengan batas maksimal cabang sah', function () {
    $this->actingAs($this->owner)->postJson(route('staff.sessions.store'), [])->assertUnprocessable()
        ->assertJsonValidationErrors(['doctor_id', 'branch_id', 'date', 'start_time', 'end_time', 'capacity']);
    $this->post(route('staff.sessions.store'), array_replace($this->attributes, ['capacity' => 10]))->assertSessionHasNoErrors();
    expect(AppointmentSession::query()->sole()->capacity)->toBe(10);
});

it('SCHED-08, D-100: kontrak daftar hanya berisi whitelist Resource count pilihan state dan filter', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    Appointment::factory()->count(2)->create(['appointment_session_id' => $session->id]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Cancelled]);
    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->component('staff/sessions/index')
        ->where('sessions.data', [[
            'id' => $session->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T01:30:00.000000Z',
            'branch_timezone' => 'Asia/Jakarta', 'capacity' => 5, 'filled_capacity' => 2, 'remaining_capacity' => 3, 'state' => 'open', 'state_label' => 'Dibuka',
            'affected_appointments' => [],
        ]])
        ->where('doctors', [['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name, 'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => 'Asia/Jakarta']], 'late_after_minutes' => 15]])
        ->where('branchQuotas', [['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]])->missing('sessionSettings')
        ->where('filters', ['date' => '2036-11-10', 'doctor_id' => null, 'branch_id' => null, 'q' => null])
        ->where('sessionStates', [['value' => 'open', 'label' => 'Dibuka'], ['value' => 'closed', 'label' => 'Ditutup'], ['value' => 'cancelled', 'label' => 'Dibatalkan']])
        ->missing('appointments')->missing('pagination'));
});

it('D-100: filter hari lokal cabang inklusif awal eksklusif akhir dan default menurut jam klinik', function () {
    $this->travelTo(now('UTC')->setTime(18, 0)); // Klinik sudah 10 November, UTC masih tanggal 9.
    foreach (['Asia/Jakarta', 'Asia/Jayapura'] as $timezone) {
        $branch = Branch::factory()->withOpeningHours()->create(['timezone' => $timezone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        $midnight = CarbonImmutable::parse('2036-11-10 00:00', $timezone)->setTimezone('UTC');
        foreach ([$midnight->subSecond(), $midnight, $midnight->addDay()->subSecond(), $midnight->addDay()] as $index => $start) {
            AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
        }
    }
    $this->actingAs($this->owner)->get(route('staff.sessions.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.date', '2036-11-10')->has('sessions.data', 4));
    $this->get(route('staff.sessions.index', ['branch_id' => $branch->id, 'doctor_id' => $this->doctor->id]))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 2)->where('filters.branch_id', $branch->id)->where('filters.doctor_id', $this->doctor->id));
});

it('D-100: daftar urut awal lalu id memuat semua state dan hanya tanggal terpilih', function () {
    $later = AppointmentSession::factory()->create($this->sessionAttributes + ['state' => SessionState::Cancelled]);
    $earlier = AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => '2036-11-10 00:00:00', 'state' => SessionState::Closed]));
    AppointmentSession::factory()->create(array_replace($this->sessionAttributes, ['starts_at' => '2036-11-11 01:00:00', 'ends_at' => '2036-11-11 01:30:00']));
    $this->actingAs($this->owner)->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page
        ->has('sessions.data', 2)->where('sessions.data.0.id', $earlier->id)->where('sessions.data.1.id', $later->id));
});

it('TC-36, D-90/100: scope pasangan tidak bocor silang dokter dan cabang', function () {
    $otherDoctor = Doctor::factory()->create();
    $otherBranch = Branch::factory()->withOpeningHours()->create();
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id, 'assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active]);
    foreach ([[$this->doctor->id, $this->branch->id], [$otherDoctor->id, $otherBranch->id], [$this->doctor->id, $otherBranch->id], [$otherDoctor->id, $this->branch->id]] as $index => [$doctorId, $branchId]) {
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctorId, 'branch_id' => $branchId, 'starts_at' => now()->addDay()->addHours($index), 'ends_at' => now()->addDay()->addHours($index + 1)]);
        $response = $this->actingAs($assistant)->patch(route('staff.sessions.update', $session), ['capacity' => 8]);
        $index < 2 ? $response->assertSessionHasNoErrors() : $response->assertNotFound();
        if ($index >= 2) {
            $this->post(route('staff.sessions.store'), array_replace($this->attributes, ['doctor_id' => $doctorId, 'branch_id' => $branchId]))->assertNotFound();
        }
    }
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10']))->assertInertia(fn (Assert $page) => $page->has('sessions.data', 2)->has('doctors', 2));
    $this->get(route('staff.sessions.index', ['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]))->assertNotFound();
});

it('D-90/92/100: perubahan scope langsung berlaku pada daftar HTTP dan Action tanpa cache', function (string $kind) {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    match ($kind) {
        'pending' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::PendingConfiguration]),
        'revoked' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]),
        'doctor' => $this->doctor->update(['is_active' => false]),
        'branch' => $this->branch->update(['is_active' => false]),
        'practice' => $this->practice->update(['is_active' => false]),
        'role' => $assistant->removeRole('assistant'),
    };
    if ($kind === 'role') {
        $assistant->givePermissionTo('schedules.manage');
    }
    if ($kind === 'revoked') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    expect(Gate::forUser($assistant)->inspect('update', $session)->status())->toBe(404);
    expect(fn () => app(UpdateSession::class)->handle($session, ['capacity' => 8], $assistant))->toThrow(AuthorizationException::class);
    $response = $this->actingAs($assistant)->patch(route('staff.sessions.update', $session), ['capacity' => 8]);
    $kind === 'pending' ? $response->assertForbidden() : $response->assertNotFound();
    $list = $this->get(route('staff.sessions.index', ['date' => '2036-11-10']));
    $kind === 'pending' ? $list->assertRedirect(route('staff.onboarding.show', DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->sole()))
        : $list->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));
    $this->assertDatabaseCount('activity_log', 0);
})->with(['pending', 'revoked', 'doctor', 'branch', 'practice', 'role']);

it('D-90/100: admin berizin tanpa scope kosong sedangkan Superadmin dapat memulihkan praktik nonaktif', function () {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $this->doctor->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    $this->practice->delete();
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $admin->givePermissionTo('schedules.manage');
    // D-244 (3): Admin tanpa cabang ditolak gerbang (403), bukan lagi 404/kosong.
    $this->actingAs($admin)->get(route('staff.sessions.index'))->assertForbidden();
    $this->post(route('staff.sessions.store'), $this->attributes)->assertForbidden();
    $this->patch(route('staff.sessions.update', $session), ['capacity' => 8])->assertForbidden();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($superadmin)->patch(route('staff.sessions.update', $session), ['capacity' => 8])->assertSessionHasNoErrors();
    $this->get(route('staff.sessions.index', ['date' => '2036-11-10', 'doctor_id' => $this->doctor->id]))->assertInertia(fn (Assert $page) => $page->has('sessions.data', 1));
});

it('D-100: filter tidak sah atau di luar scope tidak mengungkap sesi', function (array $filters, int $status) {
    $this->actingAs($this->owner)->getJson(route('staff.sessions.index', $filters))->assertStatus($status);
})->with([[['date' => '2036-02-30'], 422], [['doctor_id' => 'bukan-id'], 422], [['branch_id' => 'bukan-id'], 422], [['doctor_id' => 999999], 404], [['branch_id' => 999999], 404]]);

it('D-100: permission wajib pada tiga endpoint termasuk Superadmin', function (string $role) {
    $actor = $role === 'doctor' ? $this->owner : User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $actor->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    Role::findByName($role)->revokePermissionTo('schedules.manage');
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $this->actingAs($actor)->get(route('staff.sessions.index'))->assertForbidden();
    $this->post(route('staff.sessions.store'), $this->attributes)->assertForbidden();
    $this->patch(route('staff.sessions.update', $session), ['capacity' => 8])->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['doctor', 'assistant', 'admin', 'superadmin', 'patient']);

it('D-100: login password sementara dan persetujuan tetap menjadi gerbang', function () {
    $this->get(route('staff.sessions.index'))->assertRedirect(route('login'));
    $this->owner->update(['must_change_password' => true]);
    $this->actingAs($this->owner)->post(route('staff.sessions.store'), $this->attributes)->assertRedirect(route('temporary-password.edit'));
    $this->owner->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->owner->id)->delete();
    $this->get(route('staff.sessions.index'))->assertRedirect(route('consent.edit'));
});

it('BR-06, D-100: audit gagal merollback insert maupun perubahan sesi dan versi', function (bool $isCreate) {
    $session = AppointmentSession::factory()->create($this->sessionAttributes);
    $before = $session->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Audit gagal'));
    $attributes = array_replace($this->attributes, ['start_time' => '09:00', 'end_time' => '09:30']);
    expect(fn () => $isCreate ? app(CreateManualSession::class)->handle($attributes, $this->owner)
        : app(UpdateSession::class)->handle($session, ['capacity' => 8], $this->owner))->toThrow(RuntimeException::class, 'Audit gagal');
    expect($session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_sessions', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('D-100: kedua Action mengunci dokter sebelum sesi dan menulis audit dalam transaksi', function (bool $isCreate) {
    $session = $isCreate ? null : AppointmentSession::factory()->create($this->sessionAttributes);
    $queries = [];
    $transactionReads = [];
    DB::listen(function (QueryExecuted $query) use (&$queries, &$transactionReads): void {
        if (str_contains(strtolower($query->sql), 'for update')) {
            $queries[] = $query->sql;
        }
        if (DB::transactionLevel() > 1 && str_starts_with(strtolower($query->sql), 'select')) {
            $transactionReads[] = $query->sql;
        }
    });
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        expect(DB::transactionLevel())->toBeGreaterThan(1);
    });
    $isCreate ? app(CreateManualSession::class)->handle($this->attributes, $this->owner)
        : app(UpdateSession::class)->handle($session, ['capacity' => 8], $this->owner);
    expect($queries[0])->toContain('doctors');
    expect($transactionReads[0])->toContain('doctors')->toContain('for update');
    if (! $isCreate) {
        expect($queries[1])->toContain('appointment_sessions');
    }
})->with([false, true]);
