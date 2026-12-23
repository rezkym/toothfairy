<?php

use App\Actions\Admin\UpdateDoctorBranches;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 03:00:00', 'UTC'));
    $this->superadmin = User::factory()->withCurrentConsent()->create();
    $this->superadmin->assignRole('superadmin');
    $this->doctor = Doctor::factory()->create();
    $this->branchA = Branch::factory()->create(['name' => 'Cabang A']);
    $this->branchB = Branch::factory()->create(['name' => 'Cabang B']);
});

function dbmLink(Doctor $doctor, Branch $branch, bool $isActive = true): DoctorBranch
{
    return DoctorBranch::factory()->for($doctor)->for($branch)->create(['is_active' => $isActive]);
}

/** @return list<int> */
function dbmActiveBranchIds(Doctor $doctor): array
{
    return DoctorBranch::query()->where('doctor_id', $doctor->id)->where('is_active', true)
        ->orderBy('branch_id')->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all();
}

function dbmPut(User $actor, Doctor|int $doctor, array $payload)
{
    return test()->actingAs($actor)->putJson(route('admin.doctors.branches.update', $doctor), $payload);
}

function dbmOpenSession(Doctor $doctor, Branch $branch, AppointmentStatus $status = AppointmentStatus::Registered, int $days = 1): AppointmentSession
{
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addMinutes(30),
    ]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);

    return $session;
}

it('OPS-07, D-222: route ubah cabang praktik dokter bernama dan berbentuk persis', function () {
    expect(route('admin.doctors.branches.update', 7, absolute: false))->toBe('/admin/doctors/7/branches')
        ->and(route('admin.doctors.status.update', 7, absolute: false))->toBe('/admin/doctors/7/status');
});

it('OPS-07, D-222: superadmin menghubungkan cabang aktif ke dokter yang belum punya cabang dan toast tampil', function () {
    $this->actingAs($this->superadmin)->put(route('admin.doctors.branches.update', $this->doctor), [
        'branch_ids' => [$this->branchA->id, $this->branchB->id], 'user_id' => $this->superadmin->id, 'is_active' => false,
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.doctors.index'));

    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id, $this->branchB->id])
        ->and($this->doctor->refresh()->is_active)->toBeTrue();
    $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->component('admin/doctors')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Cabang praktik '.$this->doctor->display_name.' berhasil disimpan.']));
});

it('OPS-07, D-222: melepas cabang menonaktifkan pasangan tanpa menghapus baris dan cabang lain tetap', function () {
    $linkA = dbmLink($this->doctor, $this->branchA);
    $linkB = dbmLink($this->doctor, $this->branchB);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => [$this->branchA->id]])->assertRedirect();

    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id])
        ->and($linkB->refresh()->is_active)->toBeFalse()->and($linkA->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('doctor_branches', 2);
});

it('OPS-07, D-222: menghubungkan kembali cabang yang pernah dilepas mengaktifkan baris lama', function () {
    $linkB = dbmLink($this->doctor, $this->branchB, false);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => [$this->branchB->id]])->assertRedirect();

    expect($linkB->refresh()->is_active)->toBeTrue()->and(dbmActiveBranchIds($this->doctor))->toBe([$this->branchB->id]);
    $this->assertDatabaseCount('doctor_branches', 1);
});

it('OPS-07, D-222, D-229: daftar kosong boleh melepas semua cabang, tetapi key branch_ids wajib ada', function () {
    dbmLink($this->doctor, $this->branchA);
    dbmLink($this->doctor, $this->branchB);

    dbmPut($this->superadmin, $this->doctor, [])->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id, $this->branchB->id]);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertRedirect();
    expect(dbmActiveBranchIds($this->doctor))->toBe([]);
    $this->assertDatabaseCount('doctor_branches', 2);
});

it('D-222: cabang harus aktif ada berupa integer dan tidak berulang', function (string $case) {
    $inactive = Branch::factory()->create(['is_active' => false]);
    $ids = match ($case) {
        'inactive' => [$this->branchA->id, $inactive->id],
        'missing' => [$this->branchA->id, $inactive->id + 1000],
        'duplicate' => [$this->branchA->id, $this->branchA->id],
        'invalid' => [$this->branchA->id, 'bukan-id'],
        'not-array' => 'x',
    };

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => $ids])->assertUnprocessable()
        ->assertJsonValidationErrors($case === 'not-array' ? 'branch_ids' : 'branch_ids.1');
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['inactive', 'missing', 'duplicate', 'invalid', 'not-array']);

it('D-222, D-229: pasangan dengan cabang nonaktif tidak disentuh saat set diganti', function () {
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    $inactivePair = dbmLink($this->doctor, $inactiveBranch);
    dbmLink($this->doctor, $this->branchA);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertRedirect();

    expect($inactivePair->refresh()->is_active)->toBeTrue()
        ->and(dbmActiveBranchIds($this->doctor))->toBe([$inactiveBranch->id]);
    $activity = Activity::query()->where('description', 'update_doctor_branches')->sole();
    expect($activity->properties['before']['branch_ids'])->toBe([$this->branchA->id, $inactiveBranch->id])
        ->and($activity->properties['after']['branch_ids'])->toBe([$inactiveBranch->id]);
});

it('D-222, D-229: melepas cabang dengan jadwal rutin aktif ditolak, jadwal nonaktif dan jadwal lain tidak menahan', function () {
    $link = dbmLink($this->doctor, $this->branchB);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id, 'is_active' => true]);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertUnprocessable()
        ->assertJsonPath('errors.branch_ids.0', 'Cabang Cabang B masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.');
    expect($link->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);

    PracticeSchedule::query()->update(['is_active' => false]);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);
    PracticeSchedule::factory()->create(['branch_id' => $this->branchB->id, 'is_active' => true]);
    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertRedirect();
    expect($link->refresh()->is_active)->toBeFalse();
});

it('D-222, D-213: melepas cabang dengan pendaftaran belum selesai ditolak', function (AppointmentStatus $status) {
    $link = dbmLink($this->doctor, $this->branchB);
    dbmOpenSession($this->doctor, $this->branchB, $status);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertUnprocessable()
        ->assertJsonPath('errors.branch_ids.0', 'Cabang Cabang B masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.');
    expect($link->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Waiting,
    AppointmentStatus::InService, AppointmentStatus::Late,
]);

it('D-222, D-213, D-229: status selesai, sesi berakhir, pasangan lain, dan penugasan asisten tidak menahan pelepasan', function () {
    $link = dbmLink($this->doctor, $this->branchB);
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id,
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30),
    ]);
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled, AppointmentStatus::Completed, AppointmentStatus::NoShow] as $status) {
        Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    }
    $past = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id, 'starts_at' => now()->subHour(), 'ends_at' => now()->subMinute(),
    ]);
    Appointment::factory()->create(['appointment_session_id' => $past->id, 'status' => AppointmentStatus::Registered]);
    dbmOpenSession($this->doctor, $this->branchA, days: 2);
    dbmOpenSession(Doctor::factory()->create(), $this->branchB);
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);
    $before = $assignment->refresh()->getRawOriginal();

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertRedirect();

    expect($link->refresh()->is_active)->toBeFalse()->and($assignment->refresh()->getRawOriginal())->toBe($before);
});

it('D-222, D-229: bila satu cabang ditolak tidak ada perubahan sebagian dan jadwal didahulukan atas pendaftaran', function () {
    $linkA = dbmLink($this->doctor, $this->branchA);
    $linkB = dbmLink($this->doctor, $this->branchB);
    dbmOpenSession($this->doctor, $this->branchB);
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branchB->id]);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertUnprocessable()
        ->assertJsonPath('errors.branch_ids.0', 'Cabang Cabang B masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.');

    expect($linkA->refresh()->is_active)->toBeTrue()->and($linkB->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-222: set yang sama tidak menulis audit dan tetap memberi toast', function () {
    dbmLink($this->doctor, $this->branchA);
    $before = DoctorBranch::query()->sole()->getRawOriginal();

    $this->actingAs($this->superadmin)->put(route('admin.doctors.branches.update', $this->doctor), ['branch_ids' => [$this->branchA->id]])
        ->assertRedirect(route('admin.doctors.index'));

    expect(DoctorBranch::query()->sole()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Cabang praktik '.$this->doctor->display_name.' berhasil disimpan.',
    ]));
});

it('ACCESS-08, D-222: audit access memuat pelaku, akun dokter, scope serta before dan after cabang', function () {
    dbmLink($this->doctor, $this->branchA);
    dbmLink($this->doctor, $this->branchB);

    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => [$this->branchB->id]])->assertRedirect();

    $activity = Activity::query()->sole();
    $doctorUser = $this->doctor->user()->firstOrFail();
    expect($activity->log_name)->toBe('access')->and($activity->description)->toBe('update_doctor_branches')
        ->and($activity->causer_id)->toBe($this->superadmin->id)->and($activity->causer_type)->toBe(User::class)
        ->and($activity->subject_id)->toBe($doctorUser->id)->and($activity->subject_type)->toBe(User::class)
        ->and($activity->properties->all())->toEqual([
            'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $doctorUser->id,
            'scope' => ['doctor_id' => $this->doctor->id],
            'before' => ['branch_ids' => [$this->branchA->id, $this->branchB->id]],
            'after' => ['branch_ids' => [$this->branchB->id]],
        ]);
    expect($activity->toJson())->not->toContain($doctorUser->phone)
        ->not->toContain($doctorUser->name)
        ->not->toContain($this->doctor->display_name);
});

it('D-222: kegagalan audit membatalkan perubahan cabang', function () {
    $link = dbmLink($this->doctor, $this->branchA);
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateDoctorBranches::class)->handle($this->doctor, [$this->branchB->id], $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect($link->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('doctor_branches', 1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-08, ACCESS-09, D-222: akun tanpa branches.manage ditolak walaupun punya users.manage', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo('users.manage');
    dbmLink($this->doctor, $this->branchA);

    dbmPut($user, $this->doctor, ['branch_ids' => []])->assertForbidden();

    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id]);
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-222, D-244 (P4), D-439, D-555: pemegang izin branches.manage eksplisit non-Admin ditolak, superadmin tanpa izin juga ditolak', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439: izin langsung tanpa role Superadmin tidak membuka ubah cabang praktik dokter.
    dbmLink($this->doctor, $this->branchA);
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->givePermissionTo('branches.manage');
    dbmPut($admin, $this->doctor, ['branch_ids' => []])->assertForbidden();
    expect(Activity::query()->count())->toBe(0)->and(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id]);

    Role::findByName('superadmin', 'web')->revokePermissionTo('branches.manage');
    $this->superadmin->unsetRelation('roles');
    dbmPut($this->superadmin, $this->doctor, ['branch_ids' => []])->assertForbidden();
    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id]);
});

it('ACCESS-08, D-222: tamu tidak dapat mengubah cabang praktik dokter', function () {
    dbmLink($this->doctor, $this->branchA);

    $this->putJson(route('admin.doctors.branches.update', $this->doctor), ['branch_ids' => []])->assertUnauthorized();

    expect(dbmActiveBranchIds($this->doctor))->toBe([$this->branchA->id]);
});

it('D-62, D-64, D-222: gerbang password sementara dan persetujuan berlaku sebelum ubah cabang', function () {
    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->put(route('admin.doctors.branches.update', $this->doctor), ['branch_ids' => [$this->branchA->id]])
        ->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->put(route('admin.doctors.branches.update', $this->doctor), ['branch_ids' => [$this->branchA->id]])
        ->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('doctor_branches', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('OPS-07, D-222, D-88: dokter tanpa cabang diberi cabang lalu operableBy mengembalikan pasangan dan jadwal bisa dibuat', function () {
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = Doctor::query()->where('user_id', $doctorUser->id)->sole();
    expect(DoctorBranch::query()->operableBy($doctorUser)->count())->toBe(0)
        ->and($doctorUser->can('create', [PracticeSchedule::class, $doctor, $this->branchA]))->toBeFalse();

    dbmPut($this->superadmin, $doctor, ['branch_ids' => [$this->branchA->id]])->assertRedirect();
    $doctorUser = User::query()->findOrFail($doctorUser->id);
    $pairs = DoctorBranch::query()->operableBy($doctorUser)->get();
    expect($pairs)->toHaveCount(1)->and($pairs->sole()->branch_id)->toBe($this->branchA->id)
        ->and($doctorUser->can('create', [PracticeSchedule::class, $doctor, $this->branchA]))->toBeTrue();

    dbmPut($this->superadmin, $doctor, ['branch_ids' => []])->assertRedirect();
    expect(DoctorBranch::query()->operableBy(User::query()->findOrFail($doctorUser->id))->count())->toBe(0);
});
