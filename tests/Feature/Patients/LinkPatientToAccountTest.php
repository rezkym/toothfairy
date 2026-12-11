<?php

use App\Actions\Patients\CreateTemporaryAccount;
use App\Actions\Patients\LinkPatientToAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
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
    $this->offline = Patient::factory()->create([
        'name' => 'Pasien Offline', 'phone' => '6281355550000', 'nik' => '1234567890123456', 'address' => 'Jalan Fiktif 2',
        'medical_record_number' => 'RM-2036-00088', 'account_user_id' => null, 'relationship_to_account' => null, 'created_by_user_id' => $this->staff->id,
    ]);
    $this->appointment = Appointment::factory()->registered()->create(['patient_id' => $this->offline->id, 'appointment_session_id' => $this->session->id]);
    $this->account = User::factory()->withCurrentConsent()->create(['name' => 'Akun Pasien', 'phone' => '6281355550001'])->assignRole('patient');
    $this->payload = ['account_user_id' => $this->account->id, 'relationship_to_account' => 'self', 'identity_verified' => true];
    $this->link = fn (array $payload = [], ?Patient $patient = null) => $this->actingAs($this->staff)->postJson(
        route('staff.patients.link-account', $patient ?? $this->offline), [...$this->payload, ...$payload]);
});

it('AUTH-09, AUTH-12: petugas menautkan pasien offline ke akun setelah konfirmasi identitas, riwayat tetap, redirect ke detail dengan toast', function () {
    $response = $this->actingAs($this->staff)->post(route('staff.patients.link-account', $this->offline), $this->payload);

    $response->assertSessionHasNoErrors()->assertRedirect(route('staff.patients.show', $this->offline));
    $patient = $this->offline->refresh();
    expect($patient->account_user_id)->toBe($this->account->id)->and($patient->relationship_to_account)->toBe(FamilyRelationship::Self)
        ->and($patient->medical_record_number)->toBe('RM-2036-00088')->and($patient->phone)->toBe('6281355550000');
    expect(Appointment::query()->where('patient_id', $this->offline->id)->sole()->is($this->appointment))->toBeTrue();
    $this->get(route('staff.patients.show', $this->offline))->assertInertia(fn (Assert $page) => $page
        ->where('patient.account_user_id', $this->account->id)
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Pasien Offline ditautkan ke akun Akun Pasien.']));
    $this->actingAs($this->account)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->where('familyMembers', fn ($members) => collect($members)->contains(fn ($member) => $member['id'] === $this->offline->id)));
});

it('AUTH-12, 04-security-privacy.md §Audit: audit patients before/after tanpa alasan dan tanpa data pribadi', function () {
    ($this->link)(['relationship_to_account' => 'child'])->assertRedirect();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('patients')->and($audit->description)->toBe('link_patient_to_account')
        ->and($audit->causer->is($this->staff))->toBeTrue()->and($audit->subject->is($this->offline))->toBeTrue()
        ->and($audit->properties->all())->toEqual([
            'before' => ['account_user_id' => null, 'relationship_to_account' => null],
            'after' => ['account_user_id' => $this->account->id, 'relationship_to_account' => 'child'],
        ]);
    expect(json_encode($audit->properties))->not->toContain('1234567890123456')->not->toContain('Jalan Fiktif 2')->not->toContain('6281355550000');
    $this->assertDatabaseCount('notifications', 0);
});

it('AUTH-12: tidak ada penautan otomatis berdasarkan kesamaan nomor HP', function () {
    // Akun sementara dibuat dengan HP yang sama seperti pasien offline; sistem tidak menautkannya sendiri.
    $account = app(CreateTemporaryAccount::class)->handle(['name' => 'Pemilik Nomor Sama', 'phone' => '081355550000'], $this->staff, $this->session);
    expect($account->phone)->toBe($this->offline->phone);
    $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => '081355550000']))->assertOk();

    expect($this->offline->refresh()->account_user_id)->toBeNull()->and($this->offline->relationship_to_account)->toBeNull();
    expect(Activity::query()->where('description', 'link_patient_to_account')->count())->toBe(0);
});

it('AUTH-12: tanpa konfirmasi identitas petugas tidak ada penautan', function (Closure $payload) {
    $before = $this->offline->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->postJson(route('staff.patients.link-account', $this->offline), $payload($this->payload))->assertUnprocessable()
        ->assertJsonValidationErrors(['identity_verified' => 'Konfirmasi bahwa identitas pasien sudah diperiksa.']);
    expect($this->offline->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'absen' => [fn (array $payload) => Arr::except($payload, ['identity_verified'])],
    'false' => [fn (array $payload) => [...$payload, 'identity_verified' => false]],
    'null' => [fn (array $payload) => [...$payload, 'identity_verified' => null]],
    'nol' => [fn (array $payload) => [...$payload, 'identity_verified' => '0']],
    'tidak' => [fn (array $payload) => [...$payload, 'identity_verified' => 'tidak']],
]);

it('AUTH-09: izin patients.manage cukup, patients.move-account tidak diperlukan, tanpa patients.manage 403', function () {
    Role::findByName('doctor')->revokePermissionTo('patients.move-account');
    ($this->link)()->assertRedirect();
    expect($this->offline->refresh()->account_user_id)->toBe($this->account->id);
});

it('04-security-privacy.md §Aksi sensitif akun: tanpa patients.manage 403 tanpa perubahan, termasuk Superadmin tanpa izin, pasien dan admin', function (string $case) {
    $actor = match ($case) {
        'dokter' => tap($this->staff, fn () => Role::findByName('doctor')->revokePermissionTo('patients.manage')),
        'superadmin' => tap(User::factory()->withCurrentConsent()->create()->assignRole('superadmin'), fn () => Role::findByName('superadmin')->revokePermissionTo('patients.manage')),
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'admin' => User::factory()->withCurrentConsent()->create()->assignRole('admin'),
    };
    $before = $this->offline->refresh()->getRawOriginal();
    $this->actingAs($actor)->postJson(route('staff.patients.link-account', $this->offline), $this->payload)->assertForbidden();
    expect($this->offline->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['dokter', 'superadmin', 'pasien', 'admin']);

it('D-132, D-134: aturan detail dipakai ulang — di luar praktik 404, Superadmin boleh, asisten praktik boleh', function () {
    $foreign = Patient::factory()->create(['name' => 'Pasien Praktik Asing', 'account_user_id' => null, 'relationship_to_account' => null]);
    Appointment::factory()->create(['patient_id' => $foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
    $before = $foreign->refresh()->getRawOriginal();
    ($this->link)([], $foreign)->assertNotFound()->assertDontSee('Pasien Praktik Asing');
    $this->postJson(route('staff.patients.link-account', $foreign->id + 1000), $this->payload)->assertNotFound();
    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($admin)->post(route('staff.patients.link-account', $foreign), $this->payload)->assertRedirect();
    expect($foreign->refresh()->account_user_id)->toBe($this->account->id)->and(Activity::query()->sole()->causer->is($admin))->toBeTrue();

    $assistant = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    $second = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $this->actingAs($assistant)->post(route('staff.patients.link-account', $this->offline), [...$this->payload, 'account_user_id' => $second->id])->assertRedirect();
    expect($this->offline->refresh()->account_user_id)->toBe($second->id);
});

it('D-134: pasien yang sudah punya akun tidak ditautkan, diarahkan ke Pindahkan ke akun lain', function () {
    $owned = Patient::factory()->create(['account_user_id' => User::factory()->create()->id, 'relationship_to_account' => FamilyRelationship::Child, 'created_by_user_id' => $this->staff->id]);
    $before = $owned->refresh()->getRawOriginal();
    ($this->link)([], $owned)->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Pasien ini sudah memiliki akun. Gunakan Pindahkan ke akun lain.']);
    expect($owned->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-134: akun tujuan harus akun pasien aktif yang ada', function (string $case) {
    $target = match ($case) {
        'hilang' => ['account_user_id' => User::query()->max('id') + 1000],
        'kosong' => ['account_user_id' => null],
        'nonaktif' => ['account_user_id' => User::factory()->patientWithSelfProfile()->create(['account_status' => AccountStatus::Inactive])->id],
        'bukan role pasien' => ['account_user_id' => $this->staff->id],
    };
    ($this->link)($target)->assertUnprocessable()
        ->assertJsonValidationErrors(['account_user_id' => 'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.']);
    expect($this->offline->refresh()->account_user_id)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['hilang', 'kosong', 'nonaktif', 'bukan role pasien']);

it('D-134: hubungan wajib dan self ganda ditolak', function () {
    foreach (['', null, 'kakek'] as $value) {
        ($this->link)(['relationship_to_account' => $value])->assertUnprocessable()
            ->assertJsonValidationErrors(['relationship_to_account' => 'Pilih hubungan pasien dengan pemilik akun.']);
    }
    $withSelf = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    ($this->link)(['account_user_id' => $withSelf->id, 'relationship_to_account' => 'self'])->assertUnprocessable()
        ->assertJsonValidationErrors(['relationship_to_account' => 'Akun tujuan sudah memiliki pasien "Diri sendiri". Pilih hubungan lain.']);
    ($this->link)(['account_user_id' => $withSelf->id, 'relationship_to_account' => 'child'])->assertRedirect();
    expect($this->offline->refresh()->account_user_id)->toBe($withSelf->id);
});

it('D-134: validasi Inertia kembali dengan errors tanpa toast', function () {
    $this->actingAs($this->staff)->from(route('staff.patients.show', $this->offline))
        ->post(route('staff.patients.link-account', $this->offline), [...$this->payload, 'identity_verified' => false])
        ->assertRedirect(route('staff.patients.show', $this->offline))
        ->assertSessionHasErrors(['identity_verified' => 'Konfirmasi bahwa identitas pasien sudah diperiksa.']);
});

it('AUTH-12: Action menolak aktor di luar aturan dan membaca ulang pasien terkunci', function () {
    $action = app(LinkPatientToAccount::class);
    $outsider = User::factory()->doctor()->withCurrentConsent()->create();
    expect(fn () => $action->handle($this->offline, $this->account, FamilyRelationship::Self, $outsider))->toThrow(AuthorizationException::class);
    expect($this->offline->refresh()->account_user_id)->toBeNull();

    $stale = $this->offline;
    $this->offline->update(['account_user_id' => User::factory()->create()->id, 'relationship_to_account' => FamilyRelationship::Other]);
    expect(fn () => $action->handle($stale, $this->account, FamilyRelationship::Self, $this->staff))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('activity_log', 0);
});

it('04-security-privacy.md §Audit: kegagalan audit membatalkan penautan', function () {
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Pencatatan gagal'));
    expect(fn () => app(LinkPatientToAccount::class)->handle($this->offline, $this->account, FamilyRelationship::Self, $this->staff))
        ->toThrow(RuntimeException::class);
    expect($this->offline->refresh()->account_user_id)->toBeNull()->and($this->offline->relationship_to_account)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});
