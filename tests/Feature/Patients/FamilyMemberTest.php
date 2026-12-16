<?php

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\UpdatePatientIdentity;
use App\Enums\AssignmentStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
});

it('AUTH-16, TC-39 bagian data: dua anggota mendapat No. RM unik milik akun sesi', function () {
    $before = $this->owner->refresh()->getRawOriginal();
    $auditCount = Activity::query()->count();

    foreach (['Anak Pertama', 'Anak Kedua'] as $name) {
        $this->actingAs($this->owner)->post(route('patient.family-members.store'), ['name' => $name])
            ->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));
    }

    $patients = Patient::query()->where('account_user_id', $this->owner->id)->orderBy('id')->get();
    expect($patients)->toHaveCount(3)
        ->and($patients->pluck('medical_record_number')->unique())->toHaveCount(3)
        ->and($this->owner->refresh()->getRawOriginal())->toBe($before)
        ->and(Activity::query()->count())->toBe($auditCount);

    foreach ($patients->skip(1) as $patient) {
        expect($patient->medical_record_number)->toMatch('/^RM-\d{4}-\d{5}$/')
            ->and($patient->relationship_to_account)->toBe(FamilyRelationship::Other)
            ->and($patient->created_by_user_id)->toBe($this->owner->id)
            ->and($patient->phone)->toBeNull()
            ->and($patient->nik)->toBeNull()->and($patient->birth_date)->toBeNull()
            ->and($patient->gender)->toBeNull()->and($patient->address)->toBeNull();
    }

    $this->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('patient/family-members/index')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Anggota keluarga Anak Kedua berhasil ditambahkan.',
        ]));
});

it('AUTH-16, D-70: daftar hanya memuat pasien akun sesi termasuk diri sendiri dengan whitelist', function () {
    $member = Patient::factory()->create([
        'account_user_id' => $this->owner->id, 'relationship_to_account' => FamilyRelationship::Child,
        'nik' => '0012345678901234', 'birth_date' => '2010-06-08', 'gender' => Gender::Female,
        'address' => 'Alamat fiktif',
    ]);
    Patient::factory()->create(['account_user_id' => User::factory()->create()->id]);
    Patient::factory()->create();
    $self = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();

    $this->actingAs($this->owner)->get(route('patient.family-members.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/family-members/index')
        ->has('familyMembers', 2)->where('familyMembers.0.id', $self->id)
        ->where('familyMembers.0.relationship_label', 'Diri sendiri')
        ->where('familyMembers.0.birth_date', null)->where('familyMembers.0.gender_label', null)
        ->where('familyMembers.1', [
            'id' => $member->id, 'name' => $member->name,
            'medical_record_number' => $member->medical_record_number,
            'relationship_to_account' => 'child', 'relationship_label' => 'Anak',
            'nik' => '0012345678901234', 'birth_date' => '2010-06-08',
            'gender' => 'female', 'gender_label' => 'Perempuan', 'address' => 'Alamat fiktif',
        ])
        ->where('familyRelationships', [
            ['value' => 'child', 'label' => 'Anak'], ['value' => 'spouse', 'label' => 'Pasangan'],
            ['value' => 'parent', 'label' => 'Orang tua'], ['value' => 'other', 'label' => 'Lainnya'],
        ])->where('genders', [
            ['value' => 'male', 'label' => 'Laki-laki'], ['value' => 'female', 'label' => 'Perempuan'],
        ])
        ->missing('familyMembers.0.account_user_id')->missing('familyMembers.0.phone')
        ->missing('familyMembers.0.created_by_user_id')->missing('familyMembers.0.created_at'));
});

it('AUTH-18, D-70: tambah menerima semua identitas opsional dan hubungan keluarga', function (string $relationship) {
    $this->actingAs($this->owner)->post(route('patient.family-members.store'), [
        'name' => str_repeat('a', 150), 'relationship_to_account' => $relationship,
        'nik' => '0012345678901234', 'birth_date' => '2012-02-29', 'gender' => 'male',
        'address' => 'Alamat fiktif',
    ])->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));

    $this->assertDatabaseHas('patients', [
        'account_user_id' => $this->owner->id, 'name' => str_repeat('a', 150),
        'relationship_to_account' => $relationship, 'nik' => '0012345678901234',
        'birth_date' => '2012-02-29', 'gender' => 'male', 'address' => 'Alamat fiktif',
    ]);
})->with(['child', 'spouse', 'parent', 'other']);

it('AUTH-16, D-70: hubungan kosong memakai Lainnya dan identitas kosong menjadi null', function (mixed $relationship) {
    $this->actingAs($this->owner)->post(route('patient.family-members.store'), [
        'name' => 'Anggota Baru', 'relationship_to_account' => $relationship,
        'nik' => '', 'birth_date' => '', 'gender' => '', 'address' => '',
    ])->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));

    $this->assertDatabaseHas('patients', [
        'name' => 'Anggota Baru', 'relationship_to_account' => 'other',
        'nik' => null, 'birth_date' => null, 'gender' => null, 'address' => null,
    ]);
})->with(['null' => [null], 'kosong' => ['']]);

it('AUTH-16, D-70: field sisipan tidak mengganti akun No. RM HP atau pembuat', function () {
    $other = User::factory()->create();
    $this->actingAs($this->owner)->post(route('patient.family-members.store'), [
        'name' => 'Anggota Aman', 'account_user_id' => $other->id,
        'medical_record_number' => 'RM-2000-99999', 'phone' => $other->phone,
        'created_by_user_id' => $other->id, 'id' => $other->id,
    ])->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));

    $member = Patient::query()->where('name', 'Anggota Aman')->firstOrFail();
    expect($member->account_user_id)->toBe($this->owner->id)
        ->and($member->created_by_user_id)->toBe($this->owner->id)
        ->and($member->phone)->toBeNull()
        ->and($member->medical_record_number)->not->toBe('RM-2000-99999');
});

it('AUTH-16, D-70: tambah menolak field invalid tanpa menambah pasien', function (string $field, mixed $value) {
    $count = Patient::query()->count();
    $this->actingAs($this->owner)->postJson(route('patient.family-members.store'), [
        'name' => 'Anggota Baru', $field => $value,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Patient::query()->count())->toBe($count);
})->with([
    'nama kosong' => ['name', ''], 'nama null' => ['name', null],
    'nama bukan teks' => ['name', []], 'nama terlalu panjang' => ['name', str_repeat('a', 151)],
    'diri sendiri' => ['relationship_to_account', 'self'], 'hubungan asing' => ['relationship_to_account', 'sibling'],
    'hubungan bukan teks' => ['relationship_to_account', []],
    'NIK pendek' => ['nik', '1234'], 'NIK panjang' => ['nik', '12345678901234567'],
    'NIK huruf' => ['nik', '123456789012345x'], 'NIK bukan teks' => ['nik', 1234567890123456],
    'tanggal tidak ada' => ['birth_date', '2011-02-29'], 'format tanggal' => ['birth_date', '08/06/2010'],
    'gender asing' => ['gender', 'other'], 'alamat bukan teks' => ['address', []],
]);

it('AUTH-18, D-70: pemilik melengkapi identitas diri sendiri maupun anggota tanpa mengubah akun atau pasien lain', function (bool $isSelf) {
    $patient = $isSelf ? Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail()
        : Patient::factory()->create(['account_user_id' => $this->owner->id, 'relationship_to_account' => 'child']);
    $other = Patient::factory()->create();
    $before = $patient->refresh()->getRawOriginal();
    $otherBefore = $other->refresh()->getRawOriginal();
    $userBefore = $this->owner->refresh()->getRawOriginal();
    $auditCount = Activity::query()->count();

    $this->actingAs($this->owner)->patch(route('patient.family-members.update', $patient), [
        'nik' => '0012345678901234', 'birth_date' => '2000-02-29', 'gender' => 'female', 'address' => 'Alamat baru',
        'name' => 'Nama Sisipan', 'phone' => '6281234567890', 'account_user_id' => $other->id,
        'medical_record_number' => 'RM-2000-99999', 'relationship_to_account' => 'other',
        'created_by_user_id' => $other->id,
    ])->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));

    $patient->refresh();
    expect($patient->nik)->toBe('0012345678901234')->and($patient->birth_date->format('Y-m-d'))->toBe('2000-02-29')
        ->and($patient->gender)->toBe(Gender::Female)->and($patient->address)->toBe('Alamat baru')
        ->and(collect($patient->getRawOriginal())->except(['nik', 'birth_date', 'gender', 'address', 'updated_at'])->all())
        ->toBe(collect($before)->except(['nik', 'birth_date', 'gender', 'address', 'updated_at'])->all())
        ->and($other->refresh()->getRawOriginal())->toBe($otherBefore)
        ->and($this->owner->refresh()->getRawOriginal())->toBe($userBefore)
        ->and(Activity::query()->count())->toBe($auditCount);

    $this->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('patient/family-members/index')->hasFlash('toast', [
            'type' => 'success', 'message' => 'Identitas '.$patient->name.' berhasil diperbarui.',
        ]));
})->with([true, false]);

it('AUTH-18, D-70: PATCH parsial mempertahankan field absen dan menerima pengosongan field opsional', function () {
    $patient = Patient::factory()->create([
        'account_user_id' => $this->owner->id, 'nik' => '0012345678901234',
        'birth_date' => '2000-02-29', 'gender' => 'male', 'address' => 'Alamat lama',
    ]);
    $this->actingAs($this->owner)->patch(route('patient.family-members.update', $patient), ['address' => 'Alamat baru'])
        ->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));
    expect($patient->refresh()->nik)->toBe('0012345678901234')
        ->and($patient->birth_date->format('Y-m-d'))->toBe('2000-02-29')->and($patient->gender)->toBe(Gender::Male);

    $this->patch(route('patient.family-members.update', $patient), ['nik' => '', 'birth_date' => null, 'gender' => '', 'address' => null])
        ->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));
    expect($patient->refresh()->nik)->toBeNull()->and($patient->birth_date)->toBeNull()
        ->and($patient->gender)->toBeNull()->and($patient->address)->toBeNull();
});

it('D-493, D-517: NIK milik pasien lain ditolak dan tanggal masa depan tidak dibatasi', function () {
    Patient::factory()->create(['nik' => '0012345678901234']);
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $birthDate = now()->addYear()->format('Y-m-d');
    $this->actingAs($this->owner)->from(route('patient.family-members.index'))->patch(route('patient.family-members.update', $patient), [
        'nik' => '0012345678901234', 'birth_date' => $birthDate,
    ])->assertRedirect(route('patient.family-members.index'))
        ->assertSessionHasErrors(['nik' => 'NIK ini mungkin sudah terdaftar di klinik. Silakan hubungi klinik bila perlu bantuan.']);
    expect($patient->refresh()->nik)->toBeNull()->and($patient->birth_date)->toBeNull();

    $this->patch(route('patient.family-members.update', $patient), ['birth_date' => $birthDate])->assertSessionHasNoErrors();
    expect($patient->refresh()->birth_date->format('Y-m-d'))->toBe($birthDate);
});

it('AUTH-18, D-70: update invalid mengembalikan pesan Indonesia tanpa mengubah identitas', function (array $payload, string $field, string $message) {
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $before = $patient->getRawOriginal();
    $this->actingAs($this->owner)->patchJson(route('patient.family-members.update', $patient), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    expect($patient->refresh()->getRawOriginal())->toBe($before);
})->with([
    [['nik' => '123'], 'nik', 'NIK harus terdiri dari 16 digit.'],
    [['birth_date' => '2001-02-29'], 'birth_date', 'Tanggal lahir harus sesuai format Y-m-d.'],
    [['gender' => 'other'], 'gender', 'Jenis kelamin yang dipilih tidak valid.'],
    [['address' => []], 'address', 'Alamat harus berupa teks.'],
]);

it('AUTH-16, D-70: semua endpoint keluarga menolak tamu', function () {
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $this->get(route('patient.family-members.index'))->assertRedirect(route('login'));
    $this->post(route('patient.family-members.store'), ['name' => 'Anggota'])->assertRedirect(route('login'));
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Baru'])->assertRedirect(route('login'));
});

it('AUTH-16, D-70: role lain ditolak walaupun diberi permission book-own', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role)->givePermissionTo('appointments.book-own');
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    $patient = Patient::factory()->create(['account_user_id' => $user->id]);
    $this->actingAs($user)->get(route('patient.family-members.index'))->assertForbidden();
    $this->post(route('patient.family-members.store'), ['name' => 'Anggota'])->assertForbidden();
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Baru'])->assertForbidden();
})->with(['doctor', 'assistant', 'admin', 'superadmin']);

it('AUTH-16, D-70: role patient tanpa permission ditolak', function () {
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $this->actingAs($this->owner)->get(route('patient.family-members.index'))->assertForbidden();
    $this->post(route('patient.family-members.store'), ['name' => 'Anggota'])->assertForbidden();
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Baru'])->assertForbidden();
});

it('AUTH-07, AUTH-15: gerbang password sementara dan persetujuan tetap melindungi keluarga', function () {
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $this->owner->update(['must_change_password' => true]);
    $this->actingAs($this->owner)->get(route('patient.family-members.index'))->assertRedirect(route('temporary-password.edit'));
    $this->post(route('patient.family-members.store'), ['name' => 'Anggota'])->assertRedirect(route('temporary-password.edit'));
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Baru'])->assertRedirect(route('temporary-password.edit'));
    $user = User::factory()->patientWithSelfProfile()->create();
    $this->actingAs($user)->get(route('patient.family-members.index'))->assertRedirect(route('consent.edit'));
    $this->post(route('patient.family-members.store'), ['name' => 'Anggota'])->assertRedirect(route('consent.edit'));
    expect(Patient::query()->where('account_user_id', $user->id)->count())->toBe(1);
});

it('AUTH-16, D-70: AddFamilyMember memakai akun aktor dan penomoran yang ada', function () {
    $patient = app(AddFamilyMember::class)->handle($this->owner, ['name' => 'Anggota Action']);
    expect($patient->account_user_id)->toBe($this->owner->id)
        ->and($patient->medical_record_number)->toMatch('/^RM-\d{4}-\d{5}$/')
        ->and($patient->relationship_to_account)->toBe(FamilyRelationship::Other);
});

it('AUTH-16, D-70: Action tambah menolak aktor tanpa role patient', function () {
    $user = User::factory()->create();
    expect(fn () => app(AddFamilyMember::class)->handle($user, ['name' => 'Ditolak']))
        ->toThrow(AuthorizationException::class);
});

it('AUTH-18, D-70: UpdatePatientIdentity hanya menulis identitas meskipun Action dipanggil langsung', function () {
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    $name = $patient->name;
    $updated = app(UpdatePatientIdentity::class)->handle($patient, ['address' => 'Alamat Action', 'name' => 'Sisipan'], $this->owner);
    expect($updated->id)->toBe($patient->id)->and($updated->address)->toBe('Alamat Action')
        ->and($updated->name)->toBe($name);
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), D-70: Action update memeriksa kepemilikan terbaru sesudah pasien dipindah', function () {
    $patient = Patient::query()->where('account_user_id', $this->owner->id)->firstOrFail();
    Patient::query()->whereKey($patient->id)->update(['account_user_id' => User::factory()->create()->id]);
    $before = $patient->fresh()->getRawOriginal();
    expect(fn () => app(UpdatePatientIdentity::class)->handle($patient, ['address' => 'Sisipan'], $this->owner))
        ->toThrow(AuthorizationException::class);
    expect($patient->fresh()->getRawOriginal())->toBe($before);
});
