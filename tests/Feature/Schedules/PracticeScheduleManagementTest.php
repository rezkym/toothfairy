<?php

use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\SaveScheduleException;
use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal tidak memintanya
    $this->branch = Branch::factory()->withOpeningHours()->create();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    $this->attributes = [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00',
        'session_duration_minutes' => 30, 'default_capacity' => 5, 'is_active' => true,
    ];
});

it('TC-15, D-90, D-624: halaman mengirim kontrak whitelist dan kuota awal serta batas maksimal cabang', function () {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    $exception = ScheduleException::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10', 'reason' => 'Cuti',
    ]);
    $this->actingAs($this->owner)->get(route('staff.schedules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/schedules/index')
        ->where('practiceSchedules.data', [['id' => $schedule->id] + $this->attributes])
        ->where('scheduleExceptions.data', [[
            'id' => $exception->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
            'date' => '2036-11-10', 'reason' => 'Cuti',
        ]])
        ->where('doctors', [[
            'id' => $this->doctor->id, 'display_name' => $this->doctor->display_name,
            'branches' => [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => $this->branch->timezone]],
            'late_after_minutes' => 15, 'late_tolerance_last_change' => null,
            'late_tolerance_applies_to_other_branches' => false, // D-244 P5: kunci baru
            'late_tolerance_limit_minutes' => 120, // PK-24, D-648: jadwal 08.00–10.00 di atas
        ]])
        ->where('branchQuotas', [['branch_id' => $this->branch->id, 'initial_capacity' => 9, 'max_capacity' => 10]])
        ->missing('scheduleSettings')->missing('onboarding')->missing('lateTolerance'));
});

it('TC-15, SCHED-03/11/13, BR-06: buat ubah nonaktif dan aktif kembali dengan audit before after', function () {
    $this->actingAs($this->owner)->post(route('staff.schedules.store'), $this->attributes)
        ->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
    $schedule = PracticeSchedule::query()->sole();
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Jadwal rutin berhasil ditambahkan.',
    ]));
    $expected = $this->attributes;
    foreach ([['end_time' => '11:00', 'default_capacity' => 8], ['is_active' => false], ['is_active' => true]] as $changes) {
        $this->patch(route('staff.schedules.update', $schedule), $changes)
            ->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
        $expected = array_replace($expected, $changes);
        $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page
            ->where('practiceSchedules.data.0', ['id' => $schedule->id] + $expected)
            ->hasFlash('toast', ['type' => 'success', 'message' => 'Jadwal rutin berhasil diperbarui.']));
    }
    // D-507, D-514, D-530: sesi yang langsung terbit dibatalkan saat jadwal dinonaktifkan, satu catatan per sesi.
    expect(Activity::query()->where('description', 'auto_cancel_session')->count())
        ->toBe(AppointmentSession::query()->where('state', SessionState::Cancelled)->count())->toBeGreaterThan(0);
    $audits = Activity::query()->where('description', '!=', 'auto_cancel_session')->orderBy('id')->get();
    expect($audits)->toHaveCount(4);
    $before = null;
    foreach ([$this->attributes, array_replace($this->attributes, ['end_time' => '11:00', 'default_capacity' => 8]), array_replace($expected, ['is_active' => false]), $expected] as $index => $after) {
        $audit = $audits[$index];
        expect($audit->log_name)->toBe('schedules')->and($audit->description)->toBe($index === 0 ? 'create_practice_schedule' : 'update_practice_schedule')
            ->and($audit->subject_type)->toBe(PracticeSchedule::class)->and($audit->subject_id)->toBe($schedule->id)
            ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->causer_type)->toBe(User::class)
            ->and($audit->properties->all())->toEqual([
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'before' => $before, 'after' => $after,
            ]);
        $before = $after;
    }
    $this->assertDatabaseCount('practice_schedules', 1);
    // D-514: sesi terbit langsung saat disimpan, dan slot yang dibatalkan saat nonaktif tidak terbit lagi saat diaktifkan kembali.
    expect(AppointmentSession::query()->where('state', SessionState::Open)->count())->toBe(0);
});

it('TC-15, SCHED-04: pengecualian unik per pasangan dan tanggal, dapat diubah, pembuat tetap', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $attributes = ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10', 'reason' => null];
    $this->actingAs($assistant)->post(route('staff.schedule-exceptions.store'), $attributes + ['created_by_user_id' => $this->owner->id])
        ->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
    $exception = ScheduleException::query()->sole();
    expect($exception->created_by_user_id)->toBe($assistant->id);
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Pengecualian jadwal berhasil ditambahkan.',
    ]));
    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), $attributes)
        ->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->patch(route('staff.schedule-exceptions.update', $exception), ['date' => '2036-11-10', 'reason' => 'Cuti', 'created_by_user_id' => $this->owner->id])
        ->assertRedirect(route('staff.schedules.index'))->assertSessionHasNoErrors();
    expect($exception->refresh()->created_by_user_id)->toBe($assistant->id)->and($exception->reason)->toBe('Cuti');
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Pengecualian jadwal berhasil diperbarui.',
    ]));
    $audits = Activity::query()->orderBy('id')->get();
    foreach ([$attributes + ['created_by_user_id' => $assistant->id], array_replace($attributes, ['reason' => 'Cuti']) + ['created_by_user_id' => $assistant->id]] as $index => $after) {
        expect($audits[$index]->log_name)->toBe('schedules')
            ->and($audits[$index]->description)->toBe($index === 0 ? 'create_schedule_exception' : 'update_schedule_exception')
            ->and($audits[$index]->subject_type)->toBe(ScheduleException::class)->and($audits[$index]->subject_id)->toBe($exception->id)
            ->and($audits[$index]->causer_id)->toBe($index === 0 ? $assistant->id : $this->owner->id)
            ->and($audits[$index]->properties->all())->toEqual([
                'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
                'before' => $index === 0 ? null : $attributes + ['created_by_user_id' => $assistant->id], 'after' => $after,
            ]);
    }
    $other = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-11']);
    $this->patchJson(route('staff.schedule-exceptions.update', $exception), ['date' => $other->date->toDateString()])
        ->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->assertDatabaseCount('activity_log', 2);
});

it('TC-15, D-90: validasi jadwal menolak batas dan tipe salah tanpa data atau audit', function (array $changes, string $field) {
    $this->actingAs($this->owner)->postJson(route('staff.schedules.store'), array_replace($this->attributes, $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    [['day_of_week' => 0], 'day_of_week'], [['day_of_week' => 8], 'day_of_week'], [['day_of_week' => 1.5], 'day_of_week'],
    [['start_time' => '24:00'], 'start_time'], [['start_time' => null], 'start_time'], [['end_time' => '08:00'], 'end_time'],
    [['end_time' => '07:59'], 'end_time'], [['end_time' => '10:00:00'], 'end_time'],
    [['session_duration_minutes' => 0], 'session_duration_minutes'], [['session_duration_minutes' => 65536], 'session_duration_minutes'],
    [['session_duration_minutes' => 1.5], 'session_duration_minutes'], [['default_capacity' => 0], 'default_capacity'],
    [['default_capacity' => 65536], 'default_capacity'], [['default_capacity' => null], 'default_capacity'],
    [['default_capacity' => []], 'default_capacity'], [['is_active' => null], 'is_active'],
    [['doctor_id' => null], 'doctor_id'], [['branch_id' => 'abc'], 'branch_id'],
]);

it('TC-15, D-93: jam selesai harus setelah jam mulai dengan pesan persis pada POST dan PATCH', function (string $method, string $endTime) {
    $schedule = $method === 'patch' ? PracticeSchedule::factory()->create($this->attributes) : null;
    $this->actingAs($this->owner);
    $response = $schedule === null
        ? $this->postJson(route('staff.schedules.store'), array_replace($this->attributes, ['end_time' => $endTime]))
        : $this->patchJson(route('staff.schedules.update', $schedule), ['end_time' => $endTime]);

    $response->assertUnprocessable()->assertExactJsonStructure(['message', 'errors' => ['end_time']])
        ->assertJsonPath('errors.end_time', ['Jam selesai harus setelah jam mulai.']);
    $this->assertDatabaseCount('practice_schedules', $schedule === null ? 0 : 1);
    if ($schedule !== null) {
        expect(substr($schedule->refresh()->end_time, 0, 5))->toBe('10:00');
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with(['post', 'patch'])->with(['08:00', '07:59']);

it('TC-15, D-90, D-626, D-647: batas positif dan ISO sah (kuota sampai batas maksimal cabang, durasi sampai jam praktik jadwal), field sisipan diabaikan', function (int $day, int $capacity, int $duration) {
    $this->actingAs($this->owner)->post(route('staff.schedules.store'), array_replace($this->attributes, [
        'day_of_week' => $day, 'default_capacity' => $capacity, 'session_duration_minutes' => $duration,
        'id' => 999999, 'created_by_user_id' => 999999,
    ]))->assertSessionHasNoErrors()->assertRedirect();
    $schedule = PracticeSchedule::query()->sole();
    $this->patch(route('staff.schedules.update', $schedule), ['doctor_id' => 999999, 'branch_id' => 999999, 'is_active' => false])->assertSessionHasNoErrors();
    expect($schedule->refresh()->doctor_id)->toBe($this->doctor->id)->and($schedule->branch_id)->toBe($this->branch->id)
        ->and($schedule->default_capacity)->toBe($capacity)->and($schedule->session_duration_minutes)->toBe($duration);
})->with([[1, 1, 1], [7, 10, 120]]);

it('TC-15: PATCH parsial memvalidasi pasangan jam tersimpan', function () {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    foreach ([['start_time' => '11:00'], ['end_time' => '07:00']] as $payload) {
        $this->actingAs($this->owner)->patchJson(route('staff.schedules.update', $schedule), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('end_time');
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-15, D-90: validasi pengecualian dan pesan Indonesia', function (array $changes, string $field) {
    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10',
    ], $changes))->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('schedule_exceptions', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([[['date' => '2036-02-30'], 'date'], [['date' => null], 'date'], [['reason' => str_repeat('a', 256)], 'reason'], [['reason' => []], 'reason']]);

it('TC-15: alasan opsional dan tanggal lampau sah, unique terpisah cabang dan dokter', function () {
    $otherBranch = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2020-01-01']);
    $this->actingAs($this->owner)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id, 'date' => '2020-01-01',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson(route('staff.schedules.store'), array_replace($this->attributes, ['default_capacity' => 0]))
        ->assertUnprocessable()->assertJsonPath('errors.default_capacity.0', 'Kuota default minimal 1.');
});

it('D-90, SCHED-11: menyimpan nilai sama tidak menulis audit dan tidak mengubah sesi terbit; menonaktifkan membatalkan sesi kosongnya', function () {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $session = AppointmentSession::factory()->create(['practice_schedule_id' => $schedule->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $before = $session->refresh()->getRawOriginal();
    $scheduleBefore = $schedule->refresh()->getRawOriginal();
    $exceptionBefore = $exception->refresh()->getRawOriginal();
    $this->travel(1)->minute();
    $this->actingAs($this->owner)->patch(route('staff.schedules.update', $schedule), $this->attributes)->assertSessionHasNoErrors();
    $this->patch(route('staff.schedule-exceptions.update', $exception), ['date' => $exception->date->toDateString(), 'reason' => $exception->reason])->assertSessionHasNoErrors();
    expect($schedule->refresh()->getRawOriginal())->toBe($scheduleBefore)->and($exception->refresh()->getRawOriginal())->toBe($exceptionBefore);
    $this->assertDatabaseCount('activity_log', 0);
    expect($session->refresh()->getRawOriginal())->toBe($before);
    // D-507 (03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan): menonaktifkan jadwal membatalkan sesi kosong mendatangnya, tanpa menghapusnya.
    $this->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertSessionHasNoErrors();
    expect($session->refresh()->state)->toBe(SessionState::Cancelled);
    $this->assertDatabaseCount('appointment_sessions', 1);
});

it('D-90, ACCESS-05/06/07: perubahan scope langsung menutup daftar dan tulis tanpa cache', function (string $kind) {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->actingAs($assistant)->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->component('staff/schedules/index')->has('practiceSchedules.data', 1));
    match ($kind) {
        'pending' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::PendingConfiguration]),
        'revoked' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]),
        'practice' => $this->practice->update(['is_active' => false]),
        'branch' => $this->branch->update(['is_active' => false]),
        'doctor' => $this->doctor->update(['is_active' => false]),
        'role' => $assistant->removeRole('assistant'),
    };
    if ($kind === 'role') {
        $assistant->givePermissionTo('schedules.manage');
    }
    if ($kind === 'revoked') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    if ($kind === 'pending') {
        expect(Gate::forUser($assistant)->inspect('update', $schedule)->status())->toBe(404)
            ->and(Gate::forUser($assistant)->inspect('create', [PracticeSchedule::class, $this->doctor, $this->branch])->status())->toBe(404);
        $this->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertForbidden();
        $this->post(route('staff.schedules.store'), $this->attributes)->assertForbidden();
        $this->get(route('staff.schedules.index'))->assertRedirect(route('staff.onboarding.show', DoctorAssistantAssignment::query()->sole()));
        $this->assertDatabaseCount('activity_log', 0);

        return;
    }
    $this->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertNotFound();
    $this->post(route('staff.schedules.store'), $this->attributes)->assertNotFound();
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->component('staff/schedules/index')
        ->where('practiceSchedules.data', [])->where('scheduleExceptions.data', [])->where('doctors', []));
    $this->assertDatabaseCount('activity_log', 0);
})->with(['pending', 'revoked', 'practice', 'branch', 'doctor', 'role']);

it('D-90: Superadmin berizin memulihkan praktik nonaktif, admin berizin tetap tanpa scope', function () {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    $this->practice->update(['is_active' => false]);
    $this->doctor->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('staff.schedules.index'))->assertInertia(fn (Assert $page) => $page->component('staff/schedules/index')->has('practiceSchedules.data', 1)->has('doctors', 1));
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('admin')->givePermissionTo('schedules.manage');
    // D-244 (3): Admin tanpa cabang ditolak gerbang (403), bukan lagi 404/kosong.
    $this->actingAs($admin)->patch(route('staff.schedules.update', $schedule), ['is_active' => true])->assertForbidden();
    $this->get(route('staff.schedules.index'))->assertForbidden();
});

it('TC-11/15, D-90: input tanggal duplikat di luar scope tetap 404 tanpa membocorkan pengecualian', function () {
    $otherBranch = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id, 'date' => '2036-11-10']);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->actingAs($assistant)->postJson(route('staff.schedule-exceptions.store'), [
        'doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id, 'date' => '2036-11-10',
    ])->assertNotFound();
    $this->patchJson(route('staff.schedule-exceptions.update', $exception), ['reason' => 'Sisipan'])->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
});

it('BR-06, D-90: Action memakai nilai terbaru untuk audit dan menolak scope yang baru dicabut', function (bool $isException) {
    $record = $isException
        ? ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'reason' => 'Lama'])
        : PracticeSchedule::factory()->create($this->attributes);
    $record->newQuery()->whereKey($record->id)->update($isException ? ['reason' => 'Terbaru'] : ['default_capacity' => 9]);
    $action = app($isException ? SaveScheduleException::class : SavePracticeSchedule::class);
    $action->handle($record, $isException ? ['reason' => 'Cuti'] : ['default_capacity' => 8], $this->owner);
    expect(Activity::query()->sole()->properties['before'][$isException ? 'reason' : 'default_capacity'])->toBe($isException ? 'Terbaru' : 9);
    $this->practice->update(['is_active' => false]);
    expect(fn () => $action->handle($record, $isException ? ['reason' => 'Baru'] : ['default_capacity' => 7], $this->owner))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('activity_log', 1);
})->with([false, true]);

it('TC-15, D-90: unique database pada Action menjadi validasi Indonesia tanpa audit', function () {
    $attributes = ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10'];
    ScheduleException::factory()->create($attributes);
    try {
        app(SaveScheduleException::class)->handle(null, $attributes, $this->owner);
        $this->fail('Tanggal duplikat harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['date' => ['Tanggal sudah dipakai.']]);
    }
    $this->assertDatabaseCount('schedule_exceptions', 1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-90: permission wajib untuk semua endpoint termasuk Superadmin', function (string $role) {
    $schedule = PracticeSchedule::factory()->create($this->attributes);
    $exception = ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $user = $role === 'doctor' ? $this->owner : User::factory()->withCurrentConsent()->create();
    $user->syncRoles([$role]);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    Role::findByName($role)->revokePermissionTo('schedules.manage');
    $this->actingAs($user)->get(route('staff.schedules.index'))->assertForbidden();
    $this->post(route('staff.schedules.store'), $this->attributes)->assertForbidden();
    $this->patch(route('staff.schedules.update', $schedule), ['is_active' => false])->assertForbidden();
    $this->post(route('staff.schedule-exceptions.store'), [])->assertForbidden();
    $this->patch(route('staff.schedule-exceptions.update', $exception), [])->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'assistant', 'doctor', 'admin', 'superadmin']);

it('D-90: gerbang login password sementara dan persetujuan tetap berlaku', function () {
    $this->get(route('staff.schedules.index'))->assertRedirect(route('login'));
    $this->owner->update(['must_change_password' => true]);
    $this->actingAs($this->owner)->post(route('staff.schedules.store'), $this->attributes)->assertRedirect(route('temporary-password.edit'));
    $this->owner->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->owner->id)->delete();
    $this->get(route('staff.schedules.index'))->assertRedirect(route('consent.edit'));
});

it('BR-06, D-90: audit gagal membatalkan semua perubahan jadwal atau pengecualian', function (bool $isException, bool $isCreate) {
    $model = $isException ? ScheduleException::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]) : PracticeSchedule::factory()->create($this->attributes);
    $before = $model->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Audit gagal'));
    $action = app($isException ? SaveScheduleException::class : SavePracticeSchedule::class);
    $attributes = $isException ? ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'date' => '2036-11-10', 'reason' => 'Cuti'] : array_replace($this->attributes, ['default_capacity' => 8, 'day_of_week' => $isCreate ? 2 : 1]); // D-642: hari lain agar tidak bentrok dengan jadwal tersimpan.
    expect(fn () => $action->handle($isCreate ? null : $model, $attributes, $this->owner))->toThrow(RuntimeException::class, 'Audit gagal');
    expect($model->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount($model->getTable(), 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([[false, false], [false, true], [true, false], [true, true]]);
