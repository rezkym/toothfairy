<?php

use App\Actions\Patients\MovePatientToAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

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
    $this->newAccount = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Akun Baru Anak', 'phone' => '6281300000002']);
    $this->payload = ['account_user_id' => $this->newAccount->id, 'reason' => 'Anak sudah dewasa dan punya akun sendiri', 'relationship_to_account' => 'other'];
    $this->move = fn (array $payload = [], ?Patient $patient = null) => $this->actingAs($this->staff)->postJson(
        route('staff.patients.move-account', $patient ?? $this->child), [...$this->payload, ...$payload]);
});

it('TC-52, domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): petugas memindahkan anak ke akun lain, No. RM dan seluruh riwayat ikut, redirect ke detail dengan toast', function () {
    $response = $this->actingAs($this->staff)->post(route('staff.patients.move-account', $this->child), $this->payload);

    $response->assertSessionHasNoErrors()->assertRedirect(route('staff.patients.show', $this->child));
    $patient = $this->child->refresh();
    expect($patient->account_user_id)->toBe($this->newAccount->id)->and($patient->relationship_to_account)->toBe(FamilyRelationship::Other)
        ->and($patient->medical_record_number)->toBe('RM-2036-00077')->and($patient->name)->toBe('Anak Dewasa');
    expect(Appointment::query()->where('patient_id', $this->child->id)->count())->toBe(2)
        ->and(AppointmentEvent::query()->whereIn('appointment_id', $this->appointments->pluck('id'))->count())->toBe(2);
    $this->get(route('staff.patients.show', $this->child))->assertInertia(fn (Assert $page) => $page
        ->component('staff/patients/show')->where('patient.account_user_id', $this->newAccount->id)
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Anak Dewasa dipindahkan ke akun Akun Baru Anak.']));
});

it('TC-52, domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): akun lama langsung kehilangan akses dan akun baru melihat pasien beserta riwayatnya', function () {
    ($this->move)()->assertRedirect();

    $this->actingAs($this->mother)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->where('familyMembers', fn ($members) => collect($members)->pluck('id')->doesntContain($this->child->id)));
    $this->patchJson(route('patient.family-members.update', $this->child), ['address' => 'Dicoba akun lama'])->assertNotFound();
    $this->actingAs($this->newAccount)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->where('familyMembers', fn ($members) => collect($members)->contains(fn ($member) => $member['id'] === $this->child->id
            && $member['medical_record_number'] === 'RM-2036-00077')));
    $this->patchJson(route('patient.family-members.update', $this->child), ['address' => 'Alamat dari akun baru'])->assertRedirect();
    expect($this->child->refresh()->address)->toBe('Alamat dari akun baru')
        ->and($this->mother->ownsPatient($this->child))->toBeFalse()->and($this->newAccount->ownsPatient($this->child))->toBeTrue();
    expect(Appointment::query()->where('patient_id', $this->child->id)->count())->toBe(2);
});

it('TC-52: booking aktif ikut pindah tanpa pembatasan dan tidak mengubah sesi atau nomor antrean', function () {
    $registered = $this->appointments->first();
    $before = $registered->refresh()->getRawOriginal();
    ($this->move)()->assertRedirect();
    expect($registered->refresh()->getRawOriginal())->toBe($before)->and($registered->session->queue_version)->toBe(0);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), 04-security-privacy.md §Audit: audit patients before/after account_user_id dan relationship_to_account beserta alasan, tanpa data pribadi', function () {
    ($this->move)(['reason' => '  Anak sudah dewasa  '])->assertRedirect();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('patients')->and($audit->description)->toBe('move_patient_to_account')
        ->and($audit->causer->is($this->staff))->toBeTrue()->and($audit->subject->is($this->child))->toBeTrue()
        ->and($audit->properties->all())->toEqual([
            'before' => ['account_user_id' => $this->mother->id, 'relationship_to_account' => 'child'],
            'after' => ['account_user_id' => $this->newAccount->id, 'relationship_to_account' => 'other'],
            'reason' => 'Anak sudah dewasa',
        ]);
    expect(json_encode($audit->properties))->not->toContain('1234567890123456')->not->toContain('Jalan Fiktif 1')->not->toContain('6281300000009');
});

it('D-134: pasien dipindahkan tanpa mengubah HP nama NIK alamat atau pembuat, dan tanpa notifikasi', function () {
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)()->assertRedirect();
    $after = $this->child->refresh()->getRawOriginal();
    expect(array_values(array_diff(array_keys(array_diff_assoc($after, $before)), ['updated_at'])))->toBe(['account_user_id', 'relationship_to_account']);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-134: pasien self ke akun yang belum punya pasien self boleh, tetapi akun yang sudah punya self ditolak', function () {
    $bare = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    ($this->move)(['account_user_id' => $bare->id, 'relationship_to_account' => 'self'])->assertRedirect();
    expect($this->child->refresh()->relationship_to_account)->toBe(FamilyRelationship::Self);

    $other = Patient::factory()->create(['account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child, 'created_by_user_id' => $this->staff->id]);
    $before = $other->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->postJson(route('staff.patients.move-account', $other), [...$this->payload, 'account_user_id' => $bare->id, 'relationship_to_account' => 'self'])
        ->assertUnprocessable()->assertJsonValidationErrors(['relationship_to_account' => 'Akun tujuan sudah memiliki pasien "Diri sendiri". Pilih hubungan lain.']);
    expect($other->refresh()->getRawOriginal())->toBe($before);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), 04-security-privacy.md §Aksi sensitif akun: permission patients.move-account wajib, tanpa itu 403 tanpa perubahan atau audit', function (string $case) {
    $actor = match ($case) {
        'dokter tanpa izin' => tap($this->staff, fn () => Role::findByName('doctor')->revokePermissionTo('patients.move-account')),
        'superadmin tanpa izin' => tap(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'), fn () => Role::findByName('superadmin')->revokePermissionTo('patients.move-account')),
        'dokter tanpa patients.manage' => tap($this->staff, fn () => Role::findByName('doctor')->revokePermissionTo('patients.manage')),
        'pasien' => $this->mother,
        'admin' => User::factory()->withCurrentConsent()->create()->assignRole('admin'),
    };
    $before = $this->child->refresh()->getRawOriginal();
    $this->actingAs($actor)->postJson(route('staff.patients.move-account', $this->child), $this->payload)->assertForbidden();
    expect($this->child->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter tanpa izin', 'superadmin tanpa izin', 'dokter tanpa patients.manage', 'pasien', 'admin']);

it('D-132, D-134: aturan detail dipakai ulang — di luar praktik 404, buatan sendiri dan Superadmin boleh, asisten praktik boleh', function () {
    $foreign = Patient::factory()->create(['name' => 'Pasien Praktik Asing', 'account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['patient_id' => $foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
    $before = $foreign->refresh()->getRawOriginal();
    ($this->move)([], $foreign)->assertNotFound()->assertDontSee('Pasien Praktik Asing');
    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $foreign->update(['created_by_user_id' => $this->staff->id]);
    ($this->move)([], $foreign)->assertRedirect();
    expect($foreign->refresh()->account_user_id)->toBe($this->newAccount->id);

    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $stranger = Patient::factory()->create(['account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    $this->actingAs($admin)->post(route('staff.patients.move-account', $stranger), $this->payload)->assertRedirect();
    expect($stranger->refresh()->account_user_id)->toBe($this->newAccount->id)->and(Activity::query()->latest('id')->first()->causer->is($admin))->toBeTrue();

    $assistant = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $again = Patient::factory()->create(['account_user_id' => $this->mother->id, 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['patient_id' => $again->id, 'appointment_session_id' => $this->session->id]);
    $this->actingAs($assistant)->post(route('staff.patients.move-account', $again), $this->payload)->assertRedirect();
    expect($again->refresh()->account_user_id)->toBe($this->newAccount->id);
});

it('D-132: pasien hilang 404 dan pencabutan praktik menutup akses seketika', function () {
    $this->actingAs($this->staff)->postJson(route('staff.patients.move-account', $this->child->id + 1000), $this->payload)->assertNotFound();
    $this->doctor->update(['is_active' => false]);
    ($this->move)()->assertNotFound();
    expect($this->child->refresh()->account_user_id)->toBe($this->mother->id);
});

it('AUTH-19, D-134: alasan wajib berupa teks tidak kosong maksimal 255 karakter', function (mixed $reason) {
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)(['reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    expect($this->child->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['kosong' => '', 'spasi' => '   ', 'null' => null, 'terlalu panjang' => str_repeat('a', 256), 'bukan teks' => [['x']]]);

it('D-134: alasan kosong memakai pesan Indonesia', function () {
    ($this->move)(['reason' => ''])->assertJsonValidationErrors(['reason' => 'Alasan pemindahan wajib diisi.']);
});

it('D-134: hubungan wajib dan harus nilai enum', function (mixed $value) {
    ($this->move)(['relationship_to_account' => $value])->assertUnprocessable()
        ->assertJsonValidationErrors(['relationship_to_account' => 'Pilih hubungan pasien dengan pemilik akun.']);
    expect($this->child->refresh()->account_user_id)->toBe($this->mother->id);
})->with(['kosong' => '', 'null' => null, 'salah' => 'kakek', 'bukan teks' => [['x']]]);

it('D-134: akun tujuan harus akun pasien aktif yang ada, bukan akun asal', function (string $case) {
    $target = match ($case) {
        'hilang' => ['account_user_id' => User::query()->max('id') + 1000],
        'kosong' => ['account_user_id' => null],
        'bukan angka' => ['account_user_id' => 'abc'],
        'nonaktif' => ['account_user_id' => User::factory()->patientWithSelfProfile()->create(['account_status' => AccountStatus::Inactive])->id],
        'bukan role pasien' => ['account_user_id' => $this->staff->id],
    };
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)($target)->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.']);
    expect($this->child->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['hilang', 'kosong', 'bukan angka', 'nonaktif', 'bukan role pasien']);

it('D-134: pindah ke akun yang sama ditolak tanpa audit', function () {
    ($this->move)(['account_user_id' => $this->mother->id])->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Pasien sudah berada di akun ini.']);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-134: pasien offline tanpa akun tidak dipindah, diarahkan ke Tautkan ke akun', function () {
    $offline = Patient::factory()->create(['account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $this->staff->id]);
    ($this->move)([], $offline)->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.']);
    expect($offline->refresh()->account_user_id)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-134: validasi Inertia kembali dengan errors tanpa toast', function () {
    $this->actingAs($this->staff)->from(route('staff.patients.show', $this->child))
        ->post(route('staff.patients.move-account', $this->child), [...$this->payload, 'reason' => ''])
        ->assertRedirect(route('staff.patients.show', $this->child))->assertSessionHasErrors(['reason' => 'Alasan pemindahan wajib diisi.']);
});

it('D-134: field sisipan (nama HP No. RM pembuat) diabaikan', function () {
    $before = $this->child->refresh()->getRawOriginal();
    ($this->move)(['name' => 'Nama Baru', 'phone' => '6281111111111', 'medical_record_number' => 'RM-9999-99999', 'created_by_user_id' => $this->staff->id, 'id' => 999])->assertRedirect();
    expect(array_values(array_diff(array_keys(array_diff_assoc($this->child->refresh()->getRawOriginal(), $before)), ['updated_at'])))
        ->toBe(['account_user_id', 'relationship_to_account']);
});

it('D-134: show mengirim relationships lima nilai enum untuk dialog UI', function () {
    $this->actingAs($this->staff)->get(route('staff.patients.show', $this->child))->assertInertia(fn (Assert $page) => $page
        ->where('relationships', [
            ['value' => 'self', 'label' => 'Diri sendiri'], ['value' => 'child', 'label' => 'Anak'], ['value' => 'spouse', 'label' => 'Pasangan'],
            ['value' => 'parent', 'label' => 'Orang tua'], ['value' => 'other', 'label' => 'Lainnya'],
        ]));
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): Action menolak aktor di luar aturan dan membaca ulang pasien terkunci (model lama tidak mempertahankan akses)', function () {
    $action = app(MovePatientToAccount::class);
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();
    expect(fn () => $action->handle($this->child, $this->newAccount, 'Alasan', FamilyRelationship::Other, $outsider))->toThrow(AuthorizationException::class);
    expect(fn () => $action->handle($this->child, $this->newAccount, 'Alasan', FamilyRelationship::Other, $this->mother))->toThrow(AuthorizationException::class);
    expect($this->child->refresh()->account_user_id)->toBe($this->mother->id);

    $stale = $this->child;
    $this->child->update(['account_user_id' => $this->newAccount->id]);
    expect(fn () => $action->handle($stale, $this->newAccount, 'Alasan', FamilyRelationship::Other, $this->staff))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('activity_log', 0);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): Action mengembalikan pasien terbaru dan mencatat satu audit', function () {
    $patient = app(MovePatientToAccount::class)->handle($this->child, $this->newAccount, 'Alasan sah', FamilyRelationship::Spouse, $this->staff);
    expect($patient->account_user_id)->toBe($this->newAccount->id)->and($patient->relationship_to_account)->toBe(FamilyRelationship::Spouse);
    $this->assertDatabaseCount('activity_log', 1);
});

it('04-security-privacy.md §Audit: kegagalan audit membatalkan pemindahan', function () {
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Pencatatan gagal'));
    expect(fn () => app(MovePatientToAccount::class)->handle($this->child, $this->newAccount, 'Alasan', FamilyRelationship::Other, $this->staff))
        ->toThrow(RuntimeException::class);
    expect($this->child->refresh()->account_user_id)->toBe($this->mother->id)->and($this->child->relationship_to_account)->toBe(FamilyRelationship::Child);
    $this->assertDatabaseCount('activity_log', 0);
});
