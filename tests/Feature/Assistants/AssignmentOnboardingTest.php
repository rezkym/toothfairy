<?php

use App\Actions\Assistants\CompleteAssignmentOnboarding;
use App\Actions\Schedules\SavePracticeSchedule;
use App\Enums\AssignmentStatus;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDateTime(2036, 11, 9, 3, 0));
    $this->assistant = User::factory()->withCurrentConsent()->create();
    $this->doctor = Doctor::factory()->create(['late_after_minutes' => null]);
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assistant_user_id' => $this->assistant->id,
    ]);
    BranchSessionQuota::factory()->create(['branch_id' => $this->branch->id, 'initial_capacity' => 7, 'max_capacity' => 10]);
    $this->scheduleAttributes = [
        'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '10:00',
        'session_duration_minutes' => 30, 'default_capacity' => 7,
    ];
    $this->payload = ['late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true];
    $this->actingAs($this->assistant);
});

it('TC-13, ACCESS-05, D-92: toleransi atau konfirmasi wajib meskipun nilai lama sudah lengkap', function (string $field, mixed $value) {
    $this->doctor->update(['late_after_minutes' => 15]);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->postJson(route('staff.onboarding.complete', $this->assignment), array_replace($this->payload, [$field => $value]))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    ['late_after_minutes', null], ['late_tolerance_confirmed', null], ['late_tolerance_confirmed', false],
    ['schedules_confirmed', null], ['schedules_confirmed', false],
]);

it('TC-13, D-92: field wajib yang tidak dikirim ditolak', function (string $field) {
    $payload = $this->payload;
    unset($payload[$field]);
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with(['late_after_minutes', 'late_tolerance_confirmed', 'schedules_confirmed']);

it('TC-13, D-92: jadwal nonaktif atau pasangan dokter cabang lain tidak memenuhi syarat', function (string $scheduleScope) {
    if ($scheduleScope !== 'none') {
        PracticeSchedule::factory()->create([
            'doctor_id' => $scheduleScope === 'other_doctor' ? Doctor::factory()->create()->id : $this->doctor->id,
            'branch_id' => $scheduleScope === 'other_branch' ? Branch::factory()->withOpeningHours()->create()->id : $this->branch->id,
            'is_active' => $scheduleScope !== 'inactive',
        ]);
    }
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors('practice_schedules')
        ->assertJsonPath('errors.practice_schedules.0', 'Tambahkan atau aktifkan minimal satu jadwal praktik untuk dokter di cabang ini.');
    expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($this->assignment->configured_at)->toBeNull()->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['none', 'inactive', 'other_doctor', 'other_branch']);

it('TC-13, D-92: konfigurasi baru lengkap mengaktifkan assignment dan mencatat audit ketiga Action', function () {
    $before = $this->assignment->refresh()->getRawOriginal();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $sessionBefore = $session->refresh()->getRawOriginal();
    $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes + ['doctor_id' => 999999, 'branch_id' => 999999, 'created_by_user_id' => 999999]],
        'status' => 'revoked', 'configured_at' => '2000-01-01',
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    $this->assignment->refresh();
    expect($this->assignment->status)->toBe(AssignmentStatus::Active)
        ->and($this->assignment->configured_at->equalTo(now()))->toBeTrue()
        ->and($this->assignment->created_at->toDateTimeString())->toBe($before['created_at'])
        ->and($this->assignment->revoked_at)->toBeNull()
        ->and($this->doctor->refresh()->late_after_minutes)->toBe(15)
        ->and($session->refresh()->getRawOriginal())->toBe($sessionBefore);
    $schedule = PracticeSchedule::query()->sole();
    expect($schedule->doctor_id)->toBe($this->doctor->id)->and($schedule->branch_id)->toBe($this->branch->id)
        ->and($schedule->is_active)->toBeTrue()->and($schedule->default_capacity)->toBe(7);
    $audits = Activity::query()->orderBy('id')->get();
    // PK-24, D-648: batas toleransi dihitung sesudah baris jadwal tersimpan, jadi audit toleransi menyusul audit jadwal.
    expect($audits->pluck('log_name')->all())->toBe(['schedules', 'doctor-settings', 'access'])
        ->and($audits->pluck('causer_id')->unique()->all())->toBe([$this->assistant->id]);
    $audit = $audits->last();
    expect($audit->description)->toBe('complete_assignment_onboarding')
        ->and($audit->subject_type)->toBe(DoctorAssistantAssignment::class)->and($audit->subject_id)->toBe($this->assignment->id)
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->doctor->user_id, 'receiver_user_id' => $this->assistant->id,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'assignment_id' => $this->assignment->id],
            'before' => ['status' => 'pending_configuration', 'configured_at' => null, 'revoked_at' => null],
            'after' => ['status' => 'active', 'configured_at' => now()->toISOString(), 'revoked_at' => null],
        ]);
    $this->get(route('staff.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Onboarding berhasil diselesaikan.']));
    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeTrue();
});

it('TC-13, D-92: konfirmasi nilai lama tanpa perubahan hanya mengaudit aktivasi assignment', function () {
    $this->doctor->update(['late_after_minutes' => 15]);
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $doctorBefore = $this->doctor->refresh()->getRawOriginal();
    $scheduleBefore = $schedule->refresh()->getRawOriginal();
    $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload)->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    expect($this->doctor->refresh()->getRawOriginal())->toBe($doctorBefore)
        ->and($schedule->refresh()->getRawOriginal())->toBe($scheduleBefore)
        ->and(Activity::query()->sole()->description)->toBe('complete_assignment_onboarding');
});

it('TC-13, D-92: asisten boleh mengubah nilai dan mengaktifkan jadwal lama lewat onboarding', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'is_active' => false]);
    $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes + ['id' => $schedule->id, 'is_active' => true]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    expect($schedule->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('practice_schedules', 1);
});

it('TC-13, D-92: mematikan satu-satunya jadwal aktif membatalkan semua perubahan', function () {
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $before = $schedule->refresh()->getRawOriginal();
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes + ['id' => $schedule->id, 'is_active' => false]],
    ])->assertUnprocessable()->assertJsonValidationErrors('practice_schedules');
    expect($schedule->refresh()->getRawOriginal())->toBe($before)->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-36, D-92: ID jadwal dari pasangan lain atau hilang ditolak tanpa perubahan parsial', function (bool $missing) {
    $schedule = PracticeSchedule::factory()->create();
    $before = $schedule->refresh()->getRawOriginal();
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes + ['id' => $schedule->id + ($missing ? 1 : 0)]],
    ])->assertNotFound();
    expect($schedule->refresh()->getRawOriginal())->toBe($before)->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('TC-13, D-92: validasi toleransi dan jadwal mengikuti batas penyimpanan dan kontrak D-90', function (array $changes, string $field) {
    $this->postJson(route('staff.onboarding.complete', $this->assignment), array_replace_recursive(
        $this->payload + ['practice_schedules' => [$this->scheduleAttributes]], $changes,
    ))->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('practice_schedules', 0);
})->with([
    [['late_after_minutes' => 0], 'late_after_minutes'], [['late_after_minutes' => 65536], 'late_after_minutes'],
    [['late_after_minutes' => 1.5], 'late_after_minutes'], [['practice_schedules' => 'invalid'], 'practice_schedules'],
    [['practice_schedules' => [['day_of_week' => 8]]], 'practice_schedules.0.day_of_week'],
    [['practice_schedules' => [['start_time' => '24:00']]], 'practice_schedules.0.start_time'],
    [['practice_schedules' => [['end_time' => '08:00']]], 'practice_schedules.0.end_time'],
    [['practice_schedules' => [['end_time' => '07:59']]], 'practice_schedules.0.end_time'],
    [['practice_schedules' => [['session_duration_minutes' => 0]]], 'practice_schedules.0.session_duration_minutes'],
    [['practice_schedules' => [['default_capacity' => 65536]]], 'practice_schedules.0.default_capacity'],
    [['practice_schedules' => [['is_active' => 'invalid']]], 'practice_schedules.0.is_active'],
]);

it('TC-13, D-93: jadwal baru onboarding menolak jam selesai dengan pesan persis', function (string $endTime) {
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [array_replace($this->scheduleAttributes, ['end_time' => $endTime])],
    ])->assertUnprocessable()->assertJsonValidationErrors('practice_schedules.0.end_time')
        ->assertJsonPath('errors', ['practice_schedules.0.end_time' => ['Jam selesai harus setelah jam mulai.']]);

    expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($this->assignment->configured_at)->toBeNull()->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['08:00', '07:59']);

it('TC-13, D-93: Action onboarding menolak jam selesai dengan pesan persis dan rollback', function (string $endTime) {
    try {
        app(CompleteAssignmentOnboarding::class)->handle($this->assignment, $this->payload + [
            'practice_schedules' => [array_replace($this->scheduleAttributes, ['end_time' => $endTime])],
        ], $this->assistant);
        $this->fail('Jam selesai yang tidak setelah jam mulai harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['end_time' => ['Jam selesai harus setelah jam mulai.']]);
    }

    expect($this->assignment->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration)
        ->and($this->assignment->configured_at)->toBeNull()->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['08:00', '07:59']);

it('TC-13, D-92, D-648: batas minimum toleransi dan batas jam praktik jadwal onboarding boleh dipakai', function (int $minutes) {
    $this->post(route('staff.onboarding.complete', $this->assignment), array_replace($this->payload, [
        'late_after_minutes' => $minutes, 'practice_schedules' => [$this->scheduleAttributes],
    ]))->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    expect($this->doctor->refresh()->late_after_minutes)->toBe($minutes);
})->with([1, 120]);

it('TC-13, D-92: assignment aktif atau dicabut tidak dapat diselesaikan ulang', function (AssignmentStatus $status) {
    $this->assignment->update(['status' => $status, 'configured_at' => now()->subDay()]);
    $before = $this->assignment->refresh()->getRawOriginal();
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors('assignment')
        ->assertJsonPath('errors.assignment.0', 'Penugasan asisten ini tidak menunggu konfigurasi.');
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([AssignmentStatus::Active, AssignmentStatus::Revoked]);

it('ACCESS-05/07, D-92: praktik dokter atau cabang nonaktif menolak onboarding', function (string $inactive) {
    $this->{$inactive}->update(['is_active' => false]);
    $this->get(route('staff.onboarding.show', $this->assignment))->assertNotFound();
    $this->postJson(route('staff.onboarding.complete', $this->assignment), $this->payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['practice', 'doctor', 'branch']);

it('BR-06, D-92: kegagalan audit di tiap Action membatalkan toleransi jadwal dan aktivasi', function (string $logName) {
    Event::listen('eloquent.creating: '.Activity::class, function (Activity $activity) use ($logName): void {
        if ($activity->log_name === $logName) {
            throw new RuntimeException('Audit gagal');
        }
    });
    $before = $this->assignment->refresh()->getRawOriginal();
    expect(fn () => app(CompleteAssignmentOnboarding::class)->handle($this->assignment, $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes],
    ], $this->assistant))->toThrow(RuntimeException::class, 'Audit gagal');
    expect($this->assignment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->doctor->refresh()->late_after_minutes)->toBeNull();
    $this->assertDatabaseCount('practice_schedules', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['doctor-settings', 'schedules', 'access']);

it('TC-13, D-92: Action membaca ulang status assignment sebelum menyelesaikan', function () {
    DoctorAssistantAssignment::query()->whereKey($this->assignment->id)->update(['status' => AssignmentStatus::Revoked]);
    expect(fn () => app(CompleteAssignmentOnboarding::class)->handle($this->assignment, $this->payload, $this->assistant))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-05, D-92: konteks SavePracticeSchedule menolak assignment dicabut atau pasangan jadwal lain', function (bool $revoked) {
    $schedule = PracticeSchedule::factory()->create($revoked ? ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id] : []);
    if ($revoked) {
        DoctorAssistantAssignment::query()->whereKey($this->assignment->id)->update(['status' => AssignmentStatus::Revoked]);
    }
    expect(fn () => app(SavePracticeSchedule::class)->handle($schedule, ['default_capacity' => 8], $this->assistant, $this->assignment))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('activity_log', 0);
})->with([false, true]);

it('ACCESS-05, D-92: props halaman berisi tiga langkah dan whitelist pasangan assignment', function () {
    $this->doctor->update(['late_after_minutes' => 15]);
    $schedules = PracticeSchedule::factory()->count(2)->sequence(['is_active' => true], ['is_active' => false])
        ->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    PracticeSchedule::factory()->create();
    $this->get(route('staff.onboarding.show', $this->assignment))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/onboarding/show')
        ->has('onboarding', 5)->where('onboarding.assignment', ['id' => $this->assignment->id, 'status' => 'pending_configuration', 'status_label' => 'Perlu Konfigurasi'])
        ->where('onboarding.doctor', ['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name, 'late_after_minutes' => 15])
        ->where('onboarding.branch', ['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => 'Asia/Jakarta'])
        ->where('onboarding.steps', ['invitation' => ['completed' => true], 'late_tolerance' => ['completed' => false], 'practice_schedules' => ['completed' => false]])
        ->has('onboarding.practice_schedules', 2)->has('onboarding.practice_schedules.0', 9)
        ->where('onboarding.practice_schedules.0.id', $schedules[0]->id)->where('onboarding.practice_schedules.0.start_time', '08:00')
        ->where('onboarding.practice_schedules.1.is_active', false)->where('branchQuotas', [['branch_id' => $this->branch->id, 'initial_capacity' => 7, 'max_capacity' => 10]])->missing('scheduleSettings')
        ->missing('onboarding.assignment.assistant_user_id')->missing('onboarding.doctor.user_id')
        ->missing('onboarding.assignment.doctor_assistant_invite_id'));
});

it('ACCESS-05, D-92: index tanpa assignment aktif atau pending menampilkan kode lalu memilih pending terkecil', function () {
    $this->assignment->update(['status' => AssignmentStatus::Revoked]);
    $this->get(route('staff.onboarding.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('staff/onboarding/show')->where('onboarding.assignment', null)->where('onboarding.doctor', null)
        ->where('onboarding.branch', null)->where('onboarding.practice_schedules', [])
        ->where('onboarding.steps.invitation.completed', false));
    $this->assignment->update(['status' => AssignmentStatus::PendingConfiguration]);
    $other = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id]);
    $this->get(route('staff.onboarding.index'))->assertRedirect(route('staff.onboarding.show', $this->assignment));
    $this->post(route('staff.onboarding.complete', $this->assignment), $this->payload + [
        'practice_schedules' => [$this->scheduleAttributes],
    ])->assertRedirect(route('staff.onboarding.index'));
    $this->get(route('staff.onboarding.index'))->assertRedirect(route('staff.onboarding.show', $other));
    $other->update(['status' => AssignmentStatus::Revoked]);
    $this->get(route('staff.onboarding.index'))->assertRedirect(route('dashboard'));
});

it('ACCESS-05, D-92: seluruh akses baca dan tulis biasa terkunci meskipun ada assignment aktif lain', function (bool $hasActive) {
    if ($hasActive) {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    foreach (['dashboard', 'profile.edit', 'phone.edit', 'security.edit', 'staff.schedules.index', 'patient.family-members.index'] as $routeName) {
        $this->get(route($routeName))->assertRedirect(route('staff.onboarding.show', $this->assignment));
    }
    $this->head(route('dashboard'))->assertRedirect(route('staff.onboarding.show', $this->assignment));
    $this->patchJson(route('staff.doctors.late-tolerance.update', $this->doctor), ['late_after_minutes' => 30])->assertForbidden();
    $this->postJson(route('staff.schedules.store'), $this->scheduleAttributes + ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id])->assertForbidden();
    $this->patchJson(route('profile.update'), ['name' => 'Tidak boleh'])->assertForbidden();
    expect($this->assistant->canOperatePractice($this->doctor, $this->branch))->toBeFalse()
        ->and(Gate::forUser($this->assistant)->allows('updateLateTolerance', $this->doctor))->toBeFalse();
})->with([false, true]);

it('ACCESS-05, D-92: asisten tanpa assignment dialihkan ke langkah kode dan boleh menerima undangan serta keluar', function () {
    $newAssistant = User::factory()->withCurrentConsent()->create();
    $newAssistant->assignRole('assistant');
    $this->actingAs($newAssistant)->get(route('dashboard'))->assertRedirect(route('staff.onboarding.index'));
    $this->get(route('staff.onboarding.index'))->assertOk();
    $this->postJson(route('staff.assistant-invites.accept'), ['code' => 'ABCDEFGH'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->post(route('logout'))->assertRedirect('/');
});

it('ACCESS-05, D-92: peran dokter atau Superadmin tidak dikunci gerbang onboarding', function (string $role) {
    $this->assistant->assignRole($role);
    $this->get(route('staff.dashboard'))->assertOk();
})->with(['doctor', 'superadmin']);

it('AUTH-07, D-92: gerbang password dan persetujuan tetap lebih dahulu dari onboarding', function () {
    $this->assistant->update(['must_change_password' => true]);
    $this->get(route('staff.onboarding.show', $this->assignment))->assertRedirect(route('temporary-password.edit'));
    $this->get(route('temporary-password.edit'))->assertOk();
    $this->assistant->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->assistant->id)->delete();
    $this->get(route('staff.onboarding.show', $this->assignment))->assertRedirect(route('consent.edit'));
    $this->get(route('consent.edit'))->assertOk();
});

it('D-83/92: toast penerimaan undangan tetap sampai halaman onboarding setelah redirect gerbang', function () {
    $this->assignment->update(['status' => AssignmentStatus::Revoked]);
    DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'code_hash' => hash('sha256', 'ABCDEFG2'),
    ]);
    $this->from(route('dashboard'))->post(route('staff.assistant-invites.accept'), ['code' => 'ABCDEFG2'])
        ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(route('staff.onboarding.show', $this->assignment));
    $this->get(route('staff.onboarding.show', $this->assignment))->assertInertia(fn (Assert $page) => $page
        ->component('staff/onboarding/show')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik.']));
});
