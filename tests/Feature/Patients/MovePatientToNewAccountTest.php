<?php

use App\Actions\Patients\MovePatientToNewAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

// AUTH-19 "akun baru" [D-145 menutup celah D-134]: pindah pasien ke akun sementara baru dalam satu langkah, satu transaksi.

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Petugas Rina']);
    $this->doctor = $this->staff->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->practice->branch_id]);
    $this->mother = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Ibu Sari', 'phone' => '6281300000001']);
    $this->child = Patient::factory()->create([
        'name' => 'Anak Dewasa', 'phone' => '6281300000009', 'nik' => '1234567890123456', 'address' => 'Jalan Fiktif 1',
        'medical_record_number' => 'RM-2036-00077', 'account_user_id' => $this->mother->id,
        'relationship_to_account' => FamilyRelationship::Child, 'created_by_user_id' => $this->mother->id,
    ]);
    $this->appointments = collect([
        Appointment::factory()->registered()->create(['patient_id' => $this->child->id, 'appointment_session_id' => $this->session->id]),
        Appointment::factory()->create(['patient_id' => $this->child->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]),
    ]);
    $this->appointments->each(fn (Appointment $appointment) => AppointmentEvent::factory()->create(['appointment_id' => $appointment->id]));
    $this->payload = [
        'name' => 'Akun Baru Anak', 'phone' => '081240009876',
        'reason' => 'Anak sudah dewasa dan punya akun sendiri', 'relationship_to_account' => 'self',
    ];
    $this->move = fn (array $payload = [], ?Patient $patient = null) => $this->actingAs($this->staff)->postJson(
        route('staff.patients.move-new-account', $patient ?? $this->child), [...$this->payload, ...$payload]);
    $this->newAccount = fn () => User::query()->where('phone', '6281240009876')->first();
    $this->counts = fn () => [
        'users' => User::query()->count(), 'patients' => Patient::query()->count(), 'roles' => DB::table('model_has_roles')->count(),
        'activity' => Activity::query()->count(), 'sequences' => DB::table('number_sequences')->count(),
    ];
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): petugas memindahkan pasien ke akun baru, No. RM dan riwayat ikut, redirect ke detail dengan toast dan pesan wajib', function () {
    $response = $this->actingAs($this->staff)->post(route('staff.patients.move-new-account', $this->child), $this->payload);

    $response->assertSessionHasNoErrors()->assertRedirect(route('staff.patients.show', $this->child));
    $account = ($this->newAccount)();
    $patient = $this->child->refresh();
    expect($patient->account_user_id)->toBe($account->id)->and($patient->relationship_to_account)->toBe(FamilyRelationship::Self)
        ->and($patient->medical_record_number)->toBe('RM-2036-00077')->and($patient->name)->toBe('Anak Dewasa');
    expect(Appointment::query()->where('patient_id', $this->child->id)->count())->toBe(2)
        ->and(AppointmentEvent::query()->whereIn('appointment_id', $this->appointments->pluck('id'))->count())->toBe(2);
    $this->get(route('staff.patients.show', $this->child))->assertInertia(fn (Assert $page) => $page
        ->component('staff/patients/show')->where('patient.account_user_id', $account->id)
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Anak Dewasa dipindahkan ke akun baru Akun Baru Anak.'])
        ->hasFlash('temporaryAccountMessage', 'Minta pasien login dan mengganti password sekarang di klinik.'));
});

it('D-127, 04-security-privacy.md §Sandi awal bersama: akun baru Active role patient, password hash konstanta sementara, wajib ganti, tanpa login, consent, atau pasien self baru', function () {
    $patients = Patient::query()->count();
    $sequences = DB::table('number_sequences')->count();
    ($this->move)()->assertRedirect();

    $account = ($this->newAccount)();
    expect($account->name)->toBe('Akun Baru Anak')->and($account->phone)->toBe('6281240009876')
        ->and($account->account_status)->toBe(AccountStatus::Active)->and($account->must_change_password)->toBeTrue()
        ->and($account->password)->not->toBe(TemporaryPassword::VALUE)
        ->and(Hash::check(TemporaryPassword::VALUE, $account->password))->toBeTrue()
        ->and($account->getRoleNames()->all())->toBe(['patient'])->and($account->last_login_at)->toBeNull();
    expect(DB::table('consents')->where('user_id', $account->id)->exists())->toBeFalse();
    expect(Patient::query()->count())->toBe($patients)->and(DB::table('number_sequences')->count())->toBe($sequences)
        ->and(Patient::query()->where('account_user_id', $account->id)->pluck('id')->all())->toBe([$this->child->id]);
    $this->assertDatabaseCount('notifications', 0);
    // Gerbang password sementara D-62: akun baru wajib ganti password sebelum fitur lain.
    $this->actingAs($account)->get(route('patient.family-members.index'))->assertRedirect(route('temporary-password.edit'));
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): akun lama langsung kehilangan akses dan akun baru memiliki pasien beserta riwayatnya', function () {
    ($this->move)(['relationship_to_account' => 'other'])->assertRedirect();
    $account = ($this->newAccount)();

    $this->actingAs($this->mother)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->where('familyMembers', fn ($members) => collect($members)->pluck('id')->doesntContain($this->child->id)));
    $this->patchJson(route('patient.family-members.update', $this->child), ['address' => 'Dicoba akun lama'])->assertNotFound();
    $this->child->refresh();
    expect($this->mother->ownsPatient($this->child))->toBeFalse()->and($account->ownsPatient($this->child))->toBeTrue()
        ->and($this->child->relationship_to_account)->toBe(FamilyRelationship::Other);
    expect(Appointment::query()->where('patient_id', $this->child->id)->count())->toBe(2);
});

it('D-134, D-145: pasien dipindahkan tanpa mengubah HP nama NIK alamat atau pembuat; booking aktif tidak berubah', function () {
    $registered = $this->appointments->first();
    $appointmentBefore = $registered->refresh()->getRawOriginal();
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)()->assertRedirect();
    $after = $this->child->refresh()->getRawOriginal();
    expect(array_values(array_diff(array_keys(array_diff_assoc($after, $before)), ['updated_at'])))->toBe(['account_user_id', 'relationship_to_account']);
    expect($registered->refresh()->getRawOriginal())->toBe($appointmentBefore)->and($registered->session->queue_version)->toBe(0);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), 04-security-privacy.md §Audit: tiga audit dalam satu langkah — pembuatan akun, pemberian role, dan pindah — tanpa data pribadi atau rahasia', function () {
    Log::spy();
    ($this->move)(['reason' => '  Anak sudah dewasa  '])->assertRedirect();
    $account = ($this->newAccount)();

    expect(Activity::query()->count())->toBe(3);
    $auth = Activity::query()->where('log_name', 'auth')->sole();
    expect($auth->description)->toBe('create_temporary_account')->and($auth->causer->is($this->staff))->toBeTrue()
        ->and($auth->subject->is($account))->toBeTrue()
        ->and($auth->properties->all())->toEqual(['user_id' => $account->id, 'result' => 'success', 'method' => 'staff_patient']);
    $access = Activity::query()->where('log_name', 'access')->sole();
    expect($access->description)->toBe('assign_role')->and($access->causer->is($this->staff))->toBeTrue()->and($access->subject->is($account))->toBeTrue()
        ->and($access->properties->all())->toEqual([
            'giver_user_id' => $this->staff->id, 'receiver_user_id' => $account->id,
            'scope' => ['account_user_id' => $account->id], 'before' => ['roles' => []], 'after' => ['roles' => ['patient']],
        ]);
    $move = Activity::query()->where('log_name', 'patients')->sole();
    expect($move->description)->toBe('move_patient_to_account')->and($move->causer->is($this->staff))->toBeTrue()
        ->and($move->subject->is($this->child))->toBeTrue()->and($move->properties->all())->toEqual([
            'before' => ['account_user_id' => $this->mother->id, 'relationship_to_account' => 'child'],
            'after' => ['account_user_id' => $account->id, 'relationship_to_account' => 'self'],
            'reason' => 'Anak sudah dewasa',
        ]);
    $json = Activity::query()->get()->toJson();
    foreach ([TemporaryPassword::VALUE, $account->password, '1234567890123456', 'Jalan Fiktif 1', '6281300000009', '6281240009876', 'Akun Baru Anak'] as $secret) {
        expect($json)->not->toContain($secret);
    }
    foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $method) {
        Log::shouldNotHaveReceived($method);
    }
});

it('AUTH-12, OQ-12: tidak ada penautan otomatis — pasien offline ber-HP sama dengan akun baru tetap offline', function () {
    $offline = Patient::factory()->create(['phone' => '6281240009876', 'account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $this->staff->id]);
    ($this->move)()->assertRedirect();
    expect($offline->refresh()->account_user_id)->toBeNull()
        ->and(Patient::query()->where('account_user_id', ($this->newAccount)()->id)->count())->toBe(1);
});

it('D-145: field sisipan (role, password, status, akun tujuan, nama pasien) diabaikan', function () {
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)([
        'role' => 'doctor', 'roles' => ['superadmin'], 'password' => 'PasswordSisipan9', 'account_status' => 'inactive', 'must_change_password' => false,
        'account_user_id' => $this->mother->id, 'patient_name' => 'Nama Baru', 'medical_record_number' => 'RM-9999-99999', 'created_by_user_id' => $this->staff->id,
    ])->assertRedirect();
    $account = ($this->newAccount)();
    expect($account->getRoleNames()->all())->toBe(['patient'])->and($account->account_status)->toBe(AccountStatus::Active)
        ->and($account->must_change_password)->toBeTrue()->and(Hash::check(TemporaryPassword::VALUE, $account->password))->toBeTrue();
    $after = $this->child->refresh()->getRawOriginal();
    expect(array_values(array_diff(array_keys(array_diff_assoc($after, $before)), ['updated_at'])))->toBe(['account_user_id', 'relationship_to_account'])
        ->and($this->child->account_user_id)->toBe($account->id);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), 04-security-privacy.md §Aksi sensitif akun: permission patients.move-account wajib, tanpa itu 403 tanpa akun, perubahan, atau audit', function (string $case) {
    $actor = match ($case) {
        'dokter tanpa izin' => tap($this->staff, fn () => Role::findByName('doctor')->revokePermissionTo('patients.move-account')),
        'superadmin tanpa izin' => tap(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'), fn () => Role::findByName('superadmin')->revokePermissionTo('patients.move-account')),
        'dokter tanpa patients.manage' => tap($this->staff, fn () => Role::findByName('doctor')->revokePermissionTo('patients.manage')),
        'pasien' => $this->mother,
        'admin' => User::factory()->withCurrentConsent()->create()->assignRole('admin'),
    };
    $before = $this->child->refresh()->getRawOriginal();
    $counts = ($this->counts)();
    $this->actingAs($actor)->postJson(route('staff.patients.move-new-account', $this->child), $this->payload)->assertForbidden();
    expect($this->child->refresh()->getRawOriginal())->toBe($before)->and(($this->counts)())->toBe($counts);
})->with(['dokter tanpa izin', 'superadmin tanpa izin', 'dokter tanpa patients.manage', 'pasien', 'admin']);

it('D-132, D-145: aturan detail dipakai ulang — di luar praktik 404, buatan sendiri dan Superadmin boleh, asisten praktik boleh', function () {
    $foreign = Patient::factory()->create(['name' => 'Pasien Praktik Asing', 'account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['patient_id' => $foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
    $before = $foreign->refresh()->getRawOriginal();
    $counts = ($this->counts)();
    ($this->move)([], $foreign)->assertNotFound()->assertDontSee('Pasien Praktik Asing');
    expect($foreign->refresh()->getRawOriginal())->toBe($before)->and(($this->counts)())->toBe($counts);

    $foreign->update(['created_by_user_id' => $this->staff->id]);
    ($this->move)([], $foreign)->assertRedirect();
    expect($foreign->refresh()->account_user_id)->toBe(($this->newAccount)()->id);

    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $stranger = Patient::factory()->create(['account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    $this->actingAs($admin)->post(route('staff.patients.move-new-account', $stranger), [...$this->payload, 'phone' => '081240001111'])->assertRedirect();
    expect($stranger->refresh()->account_user_id)->toBe(User::query()->where('phone', '6281240001111')->sole()->id)
        ->and(Activity::query()->where('log_name', 'patients')->latest('id')->first()->causer->is($admin))->toBeTrue();

    $assistant = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $again = Patient::factory()->create(['account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['patient_id' => $again->id, 'appointment_session_id' => $this->session->id]);
    $this->actingAs($assistant)->post(route('staff.patients.move-new-account', $again), [...$this->payload, 'phone' => '081240002222'])->assertRedirect();
    expect($again->refresh()->account_user_id)->toBe(User::query()->where('phone', '6281240002222')->sole()->id);
});

it('D-132: pasien hilang 404 dan pencabutan praktik menutup akses seketika tanpa akun baru', function () {
    $counts = ($this->counts)();
    $this->actingAs($this->staff)->postJson(route('staff.patients.move-new-account', $this->child->id + 1000), $this->payload)->assertNotFound();
    $this->doctor->update(['is_active' => false]);
    ($this->move)()->assertNotFound();
    expect($this->child->refresh()->account_user_id)->toBe($this->mother->id)->and(($this->counts)())->toBe($counts);
});

it('domains/01-auth-account/backend.md §4: izin diperiksa sebelum cek HP — aktor tanpa hak tidak bisa menebak HP terdaftar lewat galat 422', function () {
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route('staff.patients.move-new-account', $this->child), [...$this->payload, 'phone' => $this->mother->phone])
        ->assertNotFound()->assertJsonMissingValidationErrors(['phone']);
    $this->actingAs($this->mother)->postJson(route('staff.patients.move-new-account', $this->child), [...$this->payload, 'phone' => $this->mother->phone])
        ->assertForbidden()->assertJsonMissingValidationErrors(['phone']);
});

it('AUTH-09, D-127: HP bentrok (termasuk nonaktif dan format berbeda) 422 phone tanpa akun baru atau pindah', function (bool $isActive, string $input) {
    $owner = User::factory()->patientWithSelfProfile()->create([
        'phone' => '6281240009876', 'account_status' => $isActive ? AccountStatus::Active : AccountStatus::Inactive,
    ]);
    $ownerBefore = $owner->refresh()->getRawOriginal();
    $before = $this->child->refresh()->getRawOriginal();
    $counts = ($this->counts)();
    ($this->move)(['phone' => $input])->assertUnprocessable()->assertJsonValidationErrors(['phone' => 'Nomor HP sudah dipakai.']);
    expect($owner->fresh()->getRawOriginal())->toBe($ownerBefore)->and($this->child->refresh()->getRawOriginal())->toBe($before)
        ->and(($this->counts)())->toBe($counts);
})->with([
    'aktif 08' => [true, '081240009876'], 'nonaktif 08' => [false, '081240009876'],
    'aktif +62' => [true, '+6281240009876'], 'nonaktif 62' => [false, '6281240009876'],
]);

it('AUTH-06, D-127: bentrok unique DB sesudah validasi menjadi galat HP tanpa akun baru, pindah, atau audit', function () {
    $event = 'eloquent.creating: '.User::class;
    Event::listen($event, function (User $user): void {
        DB::table('users')->insert([
            'name' => 'Pemilik Berbarengan', 'phone' => $user->phone, 'password' => Hash::make('PasswordLain9'),
            'must_change_password' => false, 'account_status' => 'active',
        ]);
    });
    $before = $this->child->refresh()->getRawOriginal();
    try {
        ($this->move)()->assertUnprocessable()->assertJsonValidationErrors(['phone' => 'Nomor HP sudah dipakai.']);
    } finally {
        Event::forget($event);
    }
    expect($this->child->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-127, D-145: nama dan HP wajib, nama maksimal 150 karakter', function (string $field, mixed $value) {
    $before = $this->child->refresh()->getRawOriginal();
    $counts = ($this->counts)();
    ($this->move)([$field => $value])->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect($this->child->refresh()->getRawOriginal())->toBe($before)->and(($this->counts)())->toBe($counts);
})->with([
    'nama kosong' => ['name', ''], 'nama spasi' => ['name', '   '], 'nama null' => ['name', null], 'nama bukan teks' => ['name', ['x']],
    'nama panjang' => ['name', str_repeat('a', 151)],
    'HP kosong' => ['phone', ''], 'HP null' => ['phone', null], 'HP bukan teks' => ['phone', ['x']], 'HP invalid' => ['phone', 'abc'],
]);

it('AUTH-19, D-134: alasan wajib teks tidak kosong maksimal 255 karakter dengan pesan Indonesia', function (mixed $reason) {
    $counts = ($this->counts)();
    ($this->move)(['reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    expect(($this->counts)())->toBe($counts);
})->with(['kosong' => '', 'spasi' => '   ', 'null' => null, 'terlalu panjang' => str_repeat('a', 256), 'bukan teks' => [['x']]]);

it('D-134: alasan kosong memakai pesan Indonesia', function () {
    ($this->move)(['reason' => ''])->assertJsonValidationErrors(['reason' => 'Alasan pemindahan wajib diisi.']);
});

it('D-134: hubungan wajib dan harus nilai enum, semua lima nilai diterima', function (mixed $value) {
    $counts = ($this->counts)();
    ($this->move)(['relationship_to_account' => $value])->assertUnprocessable()
        ->assertJsonValidationErrors(['relationship_to_account' => 'Pilih hubungan pasien dengan pemilik akun.']);
    expect(($this->counts)())->toBe($counts);
})->with(['kosong' => '', 'null' => null, 'salah' => 'kakek', 'bukan teks' => [['x']]]);

it('D-145: hubungan self, child, spouse, parent, other semuanya diterima untuk akun baru', function (string $relationship) {
    ($this->move)(['relationship_to_account' => $relationship])->assertRedirect();
    expect($this->child->refresh()->relationship_to_account)->toBe(FamilyRelationship::from($relationship));
})->with(['self', 'child', 'spouse', 'parent', 'other']);

it('D-145, D-134: pasien offline tanpa akun tidak dipindah ke akun baru, diarahkan ke Tautkan ke akun', function () {
    $offline = Patient::factory()->create(['account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $this->staff->id]);
    $counts = ($this->counts)();
    ($this->move)([], $offline)->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.']);
    expect($offline->refresh()->account_user_id)->toBeNull()->and(($this->counts)())->toBe($counts);
});

it('D-145: validasi Inertia kembali dengan errors tanpa toast', function () {
    $this->actingAs($this->staff)->from(route('staff.patients.show', $this->child))
        ->post(route('staff.patients.move-new-account', $this->child), [...$this->payload, 'reason' => ''])
        ->assertRedirect(route('staff.patients.show', $this->child))->assertSessionHasErrors(['reason' => 'Alasan pemindahan wajib diisi.']);
    $this->assertDatabaseCount('activity_log', 0);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): Action menolak aktor di luar aturan tanpa membuat akun dan membaca ulang pasien terkunci', function () {
    $action = app(MovePatientToNewAccount::class);
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();
    $counts = ($this->counts)();
    expect(fn () => $action->handle($this->child, 'Akun Baru Anak', '081240009876', 'Alasan', FamilyRelationship::Self, $outsider))->toThrow(AuthorizationException::class);
    expect(fn () => $action->handle($this->child, 'Akun Baru Anak', '081240009876', 'Alasan', FamilyRelationship::Self, $this->mother))->toThrow(AuthorizationException::class);
    expect(($this->counts)())->toBe($counts)->and($this->child->refresh()->account_user_id)->toBe($this->mother->id);

    $stale = $this->child;
    $this->child->update(['account_user_id' => null, 'relationship_to_account' => null]);
    expect(fn () => $action->handle($stale, 'Akun Baru Anak', '081240009876', 'Alasan', FamilyRelationship::Self, $this->staff))->toThrow(ValidationException::class);
    expect(($this->counts)())->toBe($counts);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): Action mengembalikan pasien terbaru dengan akun baru', function () {
    $patient = app(MovePatientToNewAccount::class)->handle($this->child, 'Akun Baru Anak', '081240009876', 'Alasan sah', FamilyRelationship::Spouse, $this->staff);
    expect($patient->account_user_id)->toBe(($this->newAccount)()->id)->and($patient->relationship_to_account)->toBe(FamilyRelationship::Spouse);
    $this->assertDatabaseCount('activity_log', 3);
});

it('04-security-privacy.md §Audit, D-145: kegagalan salah satu audit atau pembaruan pasien membatalkan akun, role, dan pindah sekaligus', function (string $failure) {
    $before = $this->child->refresh()->getRawOriginal();
    $counts = ($this->counts)();
    $event = $failure === 'pasien' ? 'eloquent.updating: '.Patient::class : 'eloquent.created: '.Activity::class;
    Event::listen($event, function ($model) use ($failure): void {
        if ($failure === 'pasien' || $model->log_name === $failure) {
            throw new RuntimeException('Penyimpanan gagal.');
        }
    });
    try {
        expect(fn () => app(MovePatientToNewAccount::class)->handle($this->child, 'Akun Baru Anak', '081240009876', 'Alasan', FamilyRelationship::Self, $this->staff))
            ->toThrow(RuntimeException::class, 'Penyimpanan gagal.');
    } finally {
        Event::forget($event);
    }
    expect($this->child->refresh()->getRawOriginal())->toBe($before)->and(($this->counts)())->toBe($counts)
        ->and(($this->newAccount)())->toBeNull();
})->with(['pasien', 'auth', 'access', 'patients']);
