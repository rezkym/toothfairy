<?php

use App\Actions\Admin\UpdateUserAccountStatus;
use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 03:00:00', 'UTC'));
    $this->superadmin = User::factory()->withCurrentConsent()->create();
    $this->superadmin->assignRole('superadmin');
    $this->target = User::factory()->withCurrentConsent()->create(['phone' => '6281234567890']);
    $this->target->assignRole('patient');
});

function usPatch(User $actor, User|int $target, string $status)
{
    return test()->actingAs($actor)->patchJson(route('admin.users.status.update', $target), ['account_status' => $status]);
}

function usStatus(User $user): string
{
    return User::query()->findOrFail($user->id)->account_status->value;
}

function usInsertSession(string $id, ?int $userId): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $userId, 'payload' => base64_encode(serialize([])), 'last_activity' => now()->timestamp,
    ]);
}

function usDoctorWithSession(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
{
    $doctorUser = User::factory()->doctor()->create();
    $doctorUser->assignRole('doctor');
    $doctor = Doctor::query()->where('user_id', $doctorUser->id)->sole();
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
    ]);

    return [$doctorUser, $session];
}

it('ACCESS-08, D-213: route status akun bernama dan berbentuk persis', function () {
    expect(route('admin.users.status.update', 7, absolute: false))->toBe('/admin/users/7/status');
});

it('ACCESS-08, OPS-05, D-213: Superadmin menonaktifkan akun; sesi akun itu dihapus, sesi lain dan tamu tetap', function () {
    config(['session.driver' => 'database']);
    $other = User::factory()->create();
    foreach (['sesi-target-1' => $this->target->id, 'sesi-target-2' => $this->target->id, 'sesi-lain' => $other->id,
        'sesi-aktor' => $this->superadmin->id, 'sesi-tamu' => null] as $id => $userId) {
        usInsertSession($id, $userId);
    }

    usPatch($this->superadmin, $this->target, 'inactive')->assertRedirect();

    expect(usStatus($this->target))->toBe('inactive');
    foreach (['sesi-target-1', 'sesi-target-2'] as $id) {
        $this->assertDatabaseMissing('sessions', ['id' => $id]);
    }
    foreach (['sesi-lain', 'sesi-aktor', 'sesi-tamu'] as $id) {
        $this->assertDatabaseHas('sessions', ['id' => $id]);
    }
    expect($other->refresh()->account_status)->toBe(AccountStatus::Active);
});

it('ACCESS-08, D-213: akun nonaktif tidak bisa masuk dan mendapat pesan netral yang sama dengan password salah; aktif kembali bisa masuk', function () {
    $this->target->update(['account_status' => AccountStatus::Inactive]);

    $this->from(route('login'))->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['credentials' => 'Nomor HP atau password salah.'])
        ->assertSessionDoesntHaveErrors(['phone', 'throttle']);

    $this->assertGuest();
    expect(User::query()->findOrFail($this->target->id)->last_login_at)->toBeNull();
    expect(Activity::query()->where('description', 'login')->where('properties->result', 'success')->count())->toBe(0);
    $failed = Activity::query()->where('description', 'login')->sole();
    expect($failed->properties['result'])->toBe('failed')->and($failed->properties['user_id'])->toBeNull();

    $this->target->update(['account_status' => AccountStatus::Active]);
    $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs(User::query()->findOrFail($this->target->id));
});

it('D-213: akun aktif tetap bisa masuk', function () {
    $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->target);
});

it('ACCESS-08, D-213: cookie "ingat saya" tidak lagi memulihkan akun yang dinonaktifkan; token ingat diputar', function () {
    $login = $this->post(route('login.store'), ['phone' => '081234567890', 'password' => 'password', 'remember' => 1]);
    $login->assertSessionHasNoErrors();
    $cookie = collect($login->headers->getCookies())->first(fn ($issued) => str_starts_with($issued->getName(), 'remember_web_'));
    $tokenBefore = User::query()->findOrFail($this->target->id)->remember_token;
    expect($cookie)->not->toBeNull()->and($tokenBefore)->not->toBeNull();

    // Kontrol: sebelum dinonaktifkan, cookie saja memulihkan akun di peramban baru.
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get(route('dashboard'));
    $this->assertAuthenticatedAs(User::query()->findOrFail($this->target->id));

    $this->flushSession();
    app('auth')->forgetGuards();
    usPatch($this->superadmin, $this->target, 'inactive')->assertRedirect();

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    expect(User::query()->findOrFail($this->target->id)->remember_token)->not->toBe($tokenBefore)->not->toBeNull();
});

it('ACCESS-08, D-213: aktifkan kembali mengubah status, tidak menghapus sesi, dan tidak mengubah password', function () {
    config(['session.driver' => 'database']);
    $this->target->update(['account_status' => AccountStatus::Inactive]);
    $passwordBefore = $this->target->refresh()->password;
    usInsertSession('sesi-sisa', $this->target->id);

    usPatch($this->superadmin, $this->target, 'active')->assertRedirect();

    $target = User::query()->findOrFail($this->target->id);
    expect($target->account_status)->toBe(AccountStatus::Active)->and($target->password)->toBe($passwordBefore)
        ->and($target->must_change_password)->toBeFalse();
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-sisa']);
});

it('OPS-05, ACCESS-08, D-213: perubahan status tercatat activitylog access before/after', function (string $from, string $to) {
    $this->target->update(['account_status' => $from]);

    usPatch($this->superadmin, $this->target, $to)->assertRedirect();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('access')->and($audit->description)->toBe('update_account_status')
        ->and($audit->causer_id)->toBe($this->superadmin->id)->and($audit->causer_type)->toBe(User::class)
        ->and($audit->subject_id)->toBe($this->target->id)->and($audit->subject_type)->toBe(User::class)
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->superadmin->id, 'receiver_user_id' => $this->target->id,
            'scope' => ['assignment_ids' => []],
            'before' => ['account_status' => $from], 'after' => ['account_status' => $to],
        ]);
    foreach ([$this->target->name, $this->target->phone] as $privateValue) {
        expect($audit->toJson())->not->toContain($privateValue);
    }
})->with([['active', 'inactive'], ['inactive', 'active']]);

it('D-213: status yang sama tidak menulis perubahan, audit, atau menghapus sesi', function (string $status) {
    config(['session.driver' => 'database']);
    $this->target->update(['account_status' => $status]);
    $tokenBefore = $this->target->refresh()->remember_token;
    usInsertSession('sesi-tetap', $this->target->id);

    usPatch($this->superadmin, $this->target, $status)->assertRedirect();

    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-tetap']);
    expect(usStatus($this->target))->toBe($status)->and(User::query()->findOrFail($this->target->id)->remember_token)->toBe($tokenBefore);
})->with(['active', 'inactive']);

it('D-213: toast sesuai arah perubahan dan kembali ke halaman asal', function (string $to, string $message) {
    $this->target->update(['account_status' => $to === 'inactive' ? 'active' : 'inactive']);

    $this->actingAs($this->superadmin)->from('/admin/users?search=abc')
        ->patch(route('admin.users.status.update', $this->target), ['account_status' => $to])
        ->assertRedirect('/admin/users?search=abc')->assertSessionHasNoErrors();

    $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => str_replace(':name', $this->target->name, $message),
    ]));
})->with([
    ['inactive', 'Akun :name dinonaktifkan.'],
    ['active', 'Akun :name diaktifkan kembali.'],
]);

it('D-213, D-49: nilai status selain active dan inactive atau hilang ditolak', function (mixed $value) {
    $this->actingAs($this->superadmin)->patchJson(route('admin.users.status.update', $this->target), ['account_status' => $value])
        ->assertUnprocessable()->assertJsonValidationErrors('account_status');

    expect(usStatus($this->target))->toBe('active');
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, '', 'suspended', 'Inactive', 1, [['inactive']]]);

it('D-213: status akun hilang dari kiriman ditolak', function () {
    $this->actingAs($this->superadmin)->patchJson(route('admin.users.status.update', $this->target), [])
        ->assertUnprocessable()->assertJsonValidationErrors('account_status');
});

it('ACCESS-08, ACCESS-09, D-220 (1): pemegang users.manage non-Superadmin boleh nonaktifkan/aktifkan akun non-Superadmin; tanpa users.manage 403; Superadmin mana pun 403', function (?string $role) {
    $actor = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $actor->assignRole($role);
    }
    $actor->givePermissionTo('users.manage');

    usPatch($actor, $this->target, 'inactive')->assertRedirect();
    expect(usStatus($this->target))->toBe('inactive');
    usPatch($actor, $this->target, 'active')->assertRedirect();
    expect(usStatus($this->target))->toBe('active');
    $this->assertDatabaseCount('activity_log', 2);

    usPatch($actor, $this->superadmin, 'inactive')->assertForbidden();
    expect(usStatus($this->superadmin))->toBe('active');
    $this->assertDatabaseCount('activity_log', 2);
})->with([null, 'patient', 'doctor']); // D-244 (3): 'admin' dikeluarkan — Admin tanpa cabang ditolak gerbang (lihat AdminWithoutBranchGateTest); pemegang non-Admin tetap teruji (P4).

it('ACCESS-08, ACCESS-09, D-213: tanpa users.manage 403 walau berperan staf', function (?string $role) {
    $actor = User::factory()->withCurrentConsent()->create();
    if ($role !== null) {
        $actor->assignRole($role);
    }

    usPatch($actor, $this->target, 'inactive')->assertForbidden();

    expect(usStatus($this->target))->toBe('active');
    $this->assertDatabaseCount('activity_log', 0);
})->with([null, 'patient', 'assistant', 'doctor', 'admin']);

it('D-213: akun sendiri tidak boleh dinonaktifkan', function () {
    usPatch($this->superadmin, $this->superadmin, 'inactive')->assertForbidden();

    expect(usStatus($this->superadmin))->toBe('active');
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-08, D-80: tamu 401, user tidak ada 404, gerbang password dan persetujuan berlaku', function () {
    $this->patchJson(route('admin.users.status.update', $this->target), ['account_status' => 'inactive'])->assertUnauthorized();
    usPatch($this->superadmin, User::query()->max('id') + 1000, 'inactive')->assertNotFound();

    $this->superadmin->update(['must_change_password' => true]);
    $this->actingAs($this->superadmin)->patch(route('admin.users.status.update', $this->target), ['account_status' => 'inactive'])
        ->assertRedirect(route('temporary-password.edit'));
    $this->superadmin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->superadmin->id)->delete();
    $this->patch(route('admin.users.status.update', $this->target), ['account_status' => 'inactive'])->assertRedirect(route('consent.edit'));
    expect(usStatus($this->target))->toBe('active');
});

it('D-213: Superadmin aktif terakhir tidak boleh dinonaktifkan walau aktor sudah nonaktif', function () {
    $inactiveSuperadmin = User::factory()->withCurrentConsent()->create(['account_status' => AccountStatus::Inactive]);
    $inactiveSuperadmin->assignRole('superadmin');

    usPatch($inactiveSuperadmin, $this->superadmin, 'inactive')->assertUnprocessable()
        ->assertJsonPath('errors.account_status.0', 'Tidak dapat dilakukan karena ini Superadmin aktif terakhir.');

    expect(usStatus($this->superadmin))->toBe('active');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-213: Superadmin boleh dinonaktifkan selama masih ada Superadmin aktif lain', function () {
    $second = User::factory()->withCurrentConsent()->create();
    $second->assignRole('superadmin');

    usPatch($this->superadmin, $second, 'inactive')->assertRedirect();

    expect(usStatus($second))->toBe('inactive')->and(usStatus($this->superadmin))->toBe('active');
});

it('D-213: kegagalan audit membatalkan perubahan status dan penghapusan sesi', function () {
    config(['session.driver' => 'database']);
    usInsertSession('sesi-target', $this->target->id);
    $tokenBefore = $this->target->refresh()->remember_token;
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, function (): void {
        throw new RuntimeException('Audit gagal.');
    });
    try {
        expect(fn () => app(UpdateUserAccountStatus::class)->handle($this->target, AccountStatus::Inactive, $this->superadmin))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(usStatus($this->target))->toBe('active')->and(User::query()->findOrFail($this->target->id)->remember_token)->toBe($tokenBefore);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-target']);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-213: dokter dengan pendaftaran belum selesai pada sesi belum berakhir tidak bisa dinonaktifkan', function (AppointmentStatus $status) {
    [$doctorUser, $session] = usDoctorWithSession(now()->addDay(), now()->addDay()->addMinutes(30));
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);

    usPatch($this->superadmin, $doctorUser, 'inactive')->assertUnprocessable()
        ->assertJsonPath('errors.account_status.0', 'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.');

    expect(usStatus($doctorUser))->toBe('active');
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Waiting,
    AppointmentStatus::InService, AppointmentStatus::Late,
]);

it('D-213: sesi yang sedang berjalan juga dihitung belum berakhir', function () {
    [$doctorUser, $session] = usDoctorWithSession(now()->subMinutes(10), now()->addMinutes(20));
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting]);

    usPatch($this->superadmin, $doctorUser, 'inactive')->assertUnprocessable()->assertJsonValidationErrors('account_status');
});

it('D-213: dokter boleh dinonaktifkan bila pendaftarannya sudah berakhir atau sesinya sudah lewat atau milik dokter lain', function () {
    [$doctorUser, $session] = usDoctorWithSession(now()->addDay(), now()->addDay()->addMinutes(30));
    foreach ([AppointmentStatus::Rejected, AppointmentStatus::Cancelled, AppointmentStatus::Completed, AppointmentStatus::NoShow] as $status) {
        Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    }
    $pastSession = AppointmentSession::factory()->create([
        'doctor_id' => $session->doctor_id, 'starts_at' => now()->subHour(), 'ends_at' => now(),
    ]);
    Appointment::factory()->create(['appointment_session_id' => $pastSession->id, 'status' => AppointmentStatus::Registered]);
    [, $otherSession] = usDoctorWithSession(now()->addDay(), now()->addDay()->addMinutes(30));
    Appointment::factory()->create(['appointment_session_id' => $otherSession->id, 'status' => AppointmentStatus::Registered]);

    usPatch($this->superadmin, $doctorUser, 'inactive')->assertRedirect();

    expect(usStatus($doctorUser))->toBe('inactive');
    expect(Doctor::query()->count())->toBe(2)->and(Appointment::query()->count())->toBe(6);
});

it('D-213: mengaktifkan kembali dokter tidak diperiksa pendaftarannya', function () {
    [$doctorUser, $session] = usDoctorWithSession(now()->addDay(), now()->addDay()->addMinutes(30));
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Registered]);
    $doctorUser->update(['account_status' => AccountStatus::Inactive]);

    usPatch($this->superadmin, $doctorUser, 'active')->assertRedirect();

    expect(usStatus($doctorUser))->toBe('active');
});

it('D-213, ACCESS-06: asisten dengan penugasan boleh dinonaktifkan; penugasan dibiarkan', function () {
    $assistant = User::factory()->create();
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => Doctor::factory(), 'assistant_user_id' => $assistant->id,
        'status' => AssignmentStatus::Active, 'configured_at' => now(),
    ]);

    usPatch($this->superadmin, $assistant, 'inactive')->assertRedirect();

    expect(usStatus($assistant))->toBe('inactive')
        ->and(DoctorAssistantAssignment::query()->sole()->status)->toBe(AssignmentStatus::Active);
});

it('D-213: pasien dengan pendaftaran mendatang boleh dinonaktifkan; pendaftaran dan pasien dibiarkan', function () {
    $patientUser = User::factory()->patientWithSelfProfile()->create();
    $appointment = Appointment::factory()->create([
        'created_by_user_id' => $patientUser->id, 'status' => AppointmentStatus::Registered,
        'patient_id' => Patient::query()->where('account_user_id', $patientUser->id)->sole()->id,
    ]);

    usPatch($this->superadmin, $patientUser, 'inactive')->assertRedirect();

    expect(usStatus($patientUser))->toBe('inactive')
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    $this->assertDatabaseCount('patients', 1);
});

it('D-213: tidak ada akun atau data yang dihapus saat menonaktifkan', function () {
    $usersBefore = DB::table('users')->count();

    usPatch($this->superadmin, $this->target, 'inactive')->assertRedirect();

    expect(DB::table('users')->count())->toBe($usersBefore);
});
