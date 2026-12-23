<?php

use App\Actions\Admin\UpdateDoctorStatus;
use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\Doctor;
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
});

function dstPatch(User $actor, Doctor|int $doctor, mixed $isActive)
{
    return test()->actingAs($actor)->patchJson(route('admin.doctors.status.update', $doctor), ['is_active' => $isActive]);
}

function dstSession(Doctor $doctor, CarbonImmutable $startsAt, CarbonImmutable $endsAt, AppointmentStatus $status): AppointmentSession
{
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);

    return $session;
}

it('OPS-07, D-222: superadmin menonaktifkan dan mengaktifkan kembali dokter tanpa menyentuh akun, cabang, dan jadwal', function () {
    $doctorUser = $this->doctor->user()->firstOrFail();
    $link = DoctorBranch::factory()->for($this->doctor)->create();
    $schedule = PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $link->branch_id]);
    $userBefore = $doctorUser->refresh()->getRawOriginal();
    $linkBefore = $link->refresh()->getRawOriginal();
    $scheduleBefore = $schedule->refresh()->getRawOriginal();

    $this->actingAs($this->superadmin)->patch(route('admin.doctors.status.update', $this->doctor), [
        'is_active' => false, 'display_name' => 'Nama Sisipan', 'user_id' => $this->superadmin->id, 'late_after_minutes' => 99,
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.doctors.index'));

    expect($this->doctor->refresh()->is_active)->toBeFalse()->and($this->doctor->display_name)->not->toBe('Nama Sisipan')
        ->and($this->doctor->user_id)->toBe($doctorUser->id)->and($this->doctor->late_after_minutes)->toBeNull()
        ->and($doctorUser->refresh()->getRawOriginal())->toBe($userBefore)
        ->and($doctorUser->account_status)->toBe(AccountStatus::Active)
        ->and($link->refresh()->getRawOriginal())->toBe($linkBefore)
        ->and($schedule->refresh()->getRawOriginal())->toBe($scheduleBefore);
    $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->component('admin/doctors')
        ->where('doctors.data.0.is_active', false)
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Dokter '.$this->doctor->display_name.' dinonaktifkan.']));

    $this->patch(route('admin.doctors.status.update', $this->doctor), ['is_active' => true])->assertRedirect(route('admin.doctors.index'));
    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->where('doctors.data.0.is_active', true)
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Dokter '.$this->doctor->display_name.' diaktifkan kembali.']));
});

it('OPS-07, D-222: dokter nonaktif tidak lagi operasional bagi akunnya lewat operableBy', function () {
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = Doctor::query()->where('user_id', $doctorUser->id)->sole();
    DoctorBranch::factory()->for($doctor)->create();
    expect(DoctorBranch::query()->operableBy($doctorUser)->count())->toBe(1);

    dstPatch($this->superadmin, $doctor, false)->assertRedirect();

    expect(DoctorBranch::query()->operableBy(User::query()->findOrFail($doctorUser->id))->count())->toBe(0);
});

it('D-222: status wajib boolean', function (mixed $value) {
    dstPatch($this->superadmin, $this->doctor, $value)->assertUnprocessable()->assertJsonValidationErrors('is_active');
    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with([[null], ['bukan-boolean'], [[]]]);

it('D-222: status tidak dikirim ditolak', function () {
    $this->actingAs($this->superadmin)->patchJson(route('admin.doctors.status.update', $this->doctor), [])
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');
});

it('D-222, D-213: dokter dengan pendaftaran belum selesai pada sesi belum berakhir tidak bisa dinonaktifkan', function (AppointmentStatus $status) {
    dstSession($this->doctor, now()->addDay(), now()->addDay()->addMinutes(30), $status);

    dstPatch($this->superadmin, $this->doctor, false)->assertUnprocessable()
        ->assertJsonPath('errors.is_active.0', 'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.');

    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Waiting,
    AppointmentStatus::InService, AppointmentStatus::Late,
]);

it('D-222, D-213: sesi yang sedang berjalan menahan, sedangkan status selesai, sesi berakhir, dan dokter lain tidak', function () {
    $running = dstSession($this->doctor, now()->subMinutes(10), now()->addMinutes(20), AppointmentStatus::Waiting);
    dstPatch($this->superadmin, $this->doctor, false)->assertUnprocessable()->assertJsonValidationErrors('is_active');

    Appointment::query()->where('appointment_session_id', $running->id)->update(['status' => AppointmentStatus::Completed]);
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled, AppointmentStatus::NoShow] as $status) {
        Appointment::factory()->create(['appointment_session_id' => $running->id, 'status' => $status]);
    }
    dstSession($this->doctor, now()->subHour(), now()->subMinute(), AppointmentStatus::Registered);
    dstSession(Doctor::factory()->create(), now()->addDay(), now()->addDay()->addMinutes(30), AppointmentStatus::Registered);

    dstPatch($this->superadmin, $this->doctor, false)->assertRedirect();
    expect($this->doctor->refresh()->is_active)->toBeFalse();
});

it('D-222, D-229: jadwal rutin aktif tidak menahan penonaktifan dan mengaktifkan kembali tidak diperiksa', function () {
    $link = DoctorBranch::factory()->for($this->doctor)->create();
    PracticeSchedule::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $link->branch_id, 'is_active' => true]);
    dstPatch($this->superadmin, $this->doctor, false)->assertRedirect();
    expect($this->doctor->refresh()->is_active)->toBeFalse();

    dstSession($this->doctor, now()->addDay(), now()->addDay()->addMinutes(30), AppointmentStatus::Registered);
    dstPatch($this->superadmin, $this->doctor, true)->assertRedirect();
    expect($this->doctor->refresh()->is_active)->toBeTrue();
});

it('D-222: status sama tidak menulis audit dan tetap memberi toast', function () {
    $before = $this->doctor->refresh()->getRawOriginal();

    $this->actingAs($this->superadmin)->patch(route('admin.doctors.status.update', $this->doctor), ['is_active' => true])
        ->assertRedirect(route('admin.doctors.index'));

    expect($this->doctor->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    $this->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Dokter '.$this->doctor->display_name.' diaktifkan kembali.',
    ]));
});

it('ACCESS-08, D-222: audit access memuat pelaku, akun dokter, scope serta before dan after status', function () {
    dstPatch($this->superadmin, $this->doctor, false)->assertRedirect();

    $activity = Activity::query()->sole();
    $doctorUser = $this->doctor->user()->firstOrFail();
    expect($activity->log_name)->toBe('access')->and($activity->description)->toBe('update_doctor_status')
        ->and($activity->causer_id)->toBe($this->superadmin->id)->and($activity->causer_type)->toBe(User::class)
        ->and($activity->subject_id)->toBe($doctorUser->id)->and($activity->subject_type)->toBe(User::class)
        ->and($activity->properties->all())->toEqual([
            'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $doctorUser->id,
            'scope' => ['doctor_id' => $this->doctor->id],
            'before' => ['is_active' => true], 'after' => ['is_active' => false],
        ]);
    expect($activity->toJson())->not->toContain($doctorUser->phone)
        ->not->toContain($doctorUser->name)
        ->not->toContain($this->doctor->display_name);

    dstPatch($this->superadmin, $this->doctor, true)->assertRedirect();
    expect(Activity::query()->latest('id')->firstOrFail()->properties['after'])->toBe(['is_active' => true]);
});

it('D-222: kegagalan audit membatalkan perubahan status', function () {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateDoctorStatus::class)->handle($this->doctor, false, $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-08, ACCESS-09, D-222: akun tanpa branches.manage ditolak walaupun punya users.manage', function (?string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $user->givePermissionTo('users.manage');

    dstPatch($user, $this->doctor, false)->assertForbidden();

    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-222, D-244 (P4), D-439, D-555: pemegang izin branches.manage eksplisit non-Admin ditolak dan superadmin tanpa izin ditolak', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439: izin langsung tanpa role Superadmin tidak membuka ubah status dokter.
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->givePermissionTo('branches.manage');
    dstPatch($admin, $this->doctor, false)->assertForbidden();
    expect(Activity::query()->count())->toBe(0)->and($this->doctor->refresh()->is_active)->toBeTrue();

    Role::findByName('superadmin', 'web')->revokePermissionTo('branches.manage');
    $this->superadmin->unsetRelation('roles');
    dstPatch($this->superadmin, $this->doctor, false)->assertForbidden();
    expect($this->doctor->refresh()->is_active)->toBeTrue();
});

it('ACCESS-08, D-222: tamu tidak dapat mengubah status dokter', function () {
    $this->patchJson(route('admin.doctors.status.update', $this->doctor), ['is_active' => false])->assertUnauthorized();

    expect($this->doctor->refresh()->is_active)->toBeTrue();
});

it('D-62, D-64, D-222: gerbang password sementara dan persetujuan berlaku sebelum ubah status dokter', function () {
    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->patch(route('admin.doctors.status.update', $this->doctor), ['is_active' => false])
        ->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->patch(route('admin.doctors.status.update', $this->doctor), ['is_active' => false])->assertRedirect(route('consent.edit'));

    expect($this->doctor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});
