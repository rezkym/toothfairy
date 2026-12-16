<?php

use App\Actions\Patients\UpdatePatientIdentity;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Petugas Rina']);
    $this->doctor = $this->staff->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->practice->branch_id]);
    $this->owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890', 'nik' => '1234567890123456',
        'medical_record_number' => 'RM-2036-00001', 'address' => 'Jalan Fiktif 1', 'birth_date' => '1990-01-02', 'gender' => 'female',
        'account_user_id' => $this->owner->id, 'relationship_to_account' => FamilyRelationship::Child]);
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    $this->foreign = Patient::factory()->create(['name' => 'Pasien Praktik Asing', 'nik' => '6543210987654321', 'address' => 'Alamat asing']);
    Appointment::factory()->create(['patient_id' => $this->foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
});

it('AUTH-18, D-132: petugas mengubah empat field identitas, redirect ke detail dengan toast, dan audit patients before/after', function () {
    $response = $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), [
        'nik' => '0012345678901234', 'birth_date' => '1991-03-04', 'gender' => 'male', 'address' => 'Jalan Baru 2',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect(route('staff.patients.show', $this->patient));
    $patient = $this->patient->refresh();
    expect($patient->nik)->toBe('0012345678901234')->and($patient->birth_date->format('Y-m-d'))->toBe('1991-03-04')
        ->and($patient->gender->value)->toBe('male')->and($patient->address)->toBe('Jalan Baru 2');
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('patients')->and($audit->description)->toBe('update_patient_identity')
        ->and($audit->causer->is($this->staff))->toBeTrue()->and($audit->subject->is($patient))->toBeTrue()
        ->and($audit->properties->all())->toEqual([
            'after' => ['address' => 'Jalan Baru 2', 'birth_date' => '1991-03-04', 'gender' => 'male', 'nik' => '0012345678901234'],
            'before' => ['address' => 'Jalan Fiktif 1', 'birth_date' => '1990-01-02', 'gender' => 'female', 'nik' => '1234567890123456'],
        ]);
    $this->get(route('staff.patients.show', $this->patient))->assertInertia(fn (Assert $page) => $page
        ->component('staff/patients/show')->where('patient.address', 'Jalan Baru 2')
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Identitas Siti Aminah berhasil diperbarui.']));
});

it('U1, D-517, D-665: NIK milik pasien lain ditolak tanpa perubahan dan tanpa audit, NIK sendiri diterima', function () {
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), ['nik' => '6543210987654321', 'address' => 'Jalan Baru 2'])
        ->assertSessionHasErrors(['nik' => 'NIK ini sudah dipakai pasien lain.']);
    expect($this->patient->refresh()->getRawOriginal())->toBe($before)->and(Activity::query()->count())->toBe(0);

    $this->patch(route('staff.patients.update', $this->patient), ['nik' => '1234567890123456', 'address' => 'Jalan Baru 2'])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->address)->toBe('Jalan Baru 2');
});

it('AUTH-18, D-132: field absen tetap dan audit hanya memuat field yang berubah', function () {
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), ['address' => 'Alamat saja'])
        ->assertSessionHasNoErrors();
    $patient = $this->patient->refresh();
    expect($patient->nik)->toBe('1234567890123456')->and($patient->birth_date->format('Y-m-d'))->toBe('1990-01-02')
        ->and($patient->gender->value)->toBe('female')->and($patient->address)->toBe('Alamat saja');
    expect(Activity::query()->sole()->properties->all())
        ->toEqual(['after' => ['address' => 'Alamat saja'], 'before' => ['address' => 'Jalan Fiktif 1']]);
});

it('AUTH-18, D-132: null atau string kosong mengosongkan field dan tercatat', function () {
    $this->actingAs($this->staff)->patchJson(route('staff.patients.update', $this->patient), [
        'nik' => null, 'birth_date' => '', 'gender' => null, 'address' => '',
    ]);
    $patient = $this->patient->refresh();
    expect($patient->nik)->toBeNull()->and($patient->birth_date)->toBeNull()->and($patient->gender)->toBeNull()->and($patient->address)->toBeNull();
    expect(Activity::query()->sole()->properties->all())->toEqual([
        'after' => ['address' => null, 'birth_date' => null, 'gender' => null, 'nik' => null],
        'before' => ['address' => 'Jalan Fiktif 1', 'birth_date' => '1990-01-02', 'gender' => 'female', 'nik' => '1234567890123456'],
    ]);
});

it('AUTH-18, D-132: nilai yang sama tidak menulis ulang dan tidak membuat audit', function () {
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), [
        'nik' => '1234567890123456', 'birth_date' => '1990-01-02', 'gender' => 'female', 'address' => 'Jalan Fiktif 1',
    ])->assertSessionHasNoErrors()->assertRedirect(route('staff.patients.show', $this->patient));
    expect($this->patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-18, D-132: nama relasi akun pembuat No. RM dan field sisipan tidak berubah', function () {
    // PK-21: phone anggota kini isian sah petugas (01-auth-account/spec.md §HP anggota dan penerima pemberitahuan, D-453, D-480),
    // jadi dikeluarkan dari field sisipan; harapannya diuji di test HP di bawah.
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), [
        'name' => 'Nama Baru', 'medical_record_number' => 'RM-9999-99999', 'account_user_id' => null,
        'relationship_to_account' => 'other', 'created_by_user_id' => $this->staff->id, 'id' => 999, 'address' => 'Alamat baru',
    ])->assertSessionHasNoErrors();
    $after = $this->patient->refresh()->getRawOriginal();
    $changed = array_keys(array_diff_assoc($after, $before));
    expect($changed)->toContain('address')->and(array_diff($changed, ['address', 'updated_at']))->toBe([]);
    expect(Activity::query()->sole()->properties->all())
        ->toEqual(['after' => ['address' => 'Alamat baru'], 'before' => ['address' => 'Jalan Fiktif 1']]);
});

it('AUTH-18, D-132: validasi memakai pesan Indonesia dan tidak menulis data atau audit', function (array $payload, string $field, string $message) {
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patchJson(route('staff.patients.update', $this->patient), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    expect($this->patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'nik pendek' => [['nik' => '123'], 'nik', 'NIK harus terdiri dari 16 digit.'],
    'nik huruf' => [['nik' => 'abcdefghijklmnop'], 'nik', 'NIK harus terdiri dari 16 digit.'],
    'nik bukan teks' => [['nik' => ['x']], 'nik', 'NIK harus berupa teks.'],
    'tanggal salah' => [['birth_date' => '02-01-1990'], 'birth_date', 'Tanggal lahir harus sesuai format Y-m-d.'],
    'gender salah' => [['gender' => 'lain'], 'gender', 'Jenis kelamin yang dipilih tidak valid.'],
    'alamat bukan teks' => [['address' => ['x']], 'address', 'Alamat harus berupa teks.'],
]);

it('D-132: validasi Inertia kembali dengan errors tanpa toast', function () {
    $this->actingAs($this->staff)->from(route('staff.patients.show', $this->patient))
        ->patch(route('staff.patients.update', $this->patient), ['nik' => '1'])
        ->assertRedirect(route('staff.patients.show', $this->patient))->assertSessionHasErrors(['nik' => 'NIK harus terdiri dari 16 digit.']);
});

it('D-132: pasien di luar aturan detail 404 tanpa perubahan audit atau kebocoran', function (string $case) {
    $target = match ($case) {
        'praktik asing' => $this->foreign,
        'dibuat petugas lain' => tap($this->foreign)->update(['created_by_user_id' => User::factory()->create()->id]),
        'hilang' => null,
    };
    $before = $target?->refresh()->getRawOriginal();
    $url = route('staff.patients.update', $target?->id ?? $this->foreign->id + 1000);
    $this->actingAs($this->staff)->patchJson($url, ['address' => 'Dicoba ubah'])->assertNotFound()->assertDontSee('Pasien Praktik Asing');
    expect($target?->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['praktik asing', 'dibuat petugas lain', 'hilang']);

it('D-132: pasien buatan petugas yang belum pernah terdaftar boleh diubah', function () {
    $this->foreign->update(['created_by_user_id' => $this->staff->id]);
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->foreign), ['address' => 'Alamat dilengkapi'])
        ->assertRedirect(route('staff.patients.show', $this->foreign));
    expect($this->foreign->refresh()->address)->toBe('Alamat dilengkapi')->and(Activity::query()->sole()->causer->is($this->staff))->toBeTrue();
});

it('D-132: Superadmin berizin mengubah pasien mana pun dengan audit atas namanya', function () {
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($admin)->patch(route('staff.patients.update', $this->foreign), ['address' => 'Diubah Superadmin'])->assertSessionHasNoErrors();
    expect($this->foreign->refresh()->address)->toBe('Diubah Superadmin')->and(Activity::query()->sole()->causer->is($admin))->toBeTrue();
});

it('D-132: tanpa patients.manage 403 tanpa perubahan termasuk Superadmin pasien dan admin', function (string $role) {
    if ($role === 'superadmin') {
        Role::findByName('superadmin')->revokePermissionTo('patients.manage');
    }
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($user)->patchJson(route('staff.patients.update', $this->patient), ['address' => 'Dicoba ubah'])->assertForbidden();
    expect($this->patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['superadmin', 'patient', 'admin']);

it('D-70, D-132: pemilik akun tetap mengubah lewat route keluarga tanpa audit', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $own = Patient::query()->where('account_user_id', $owner->id)->sole();
    $this->actingAs($owner)->patch(route('patient.family-members.update', $own), ['address' => 'Alamat pemilik'])->assertSessionHasNoErrors();
    expect($own->refresh()->address)->toBe('Alamat pemilik');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-132: Action mengaudit hanya bila dipanggil sebagai petugas dan menolak di luar aturan', function () {
    $action = app(UpdatePatientIdentity::class);
    expect(fn () => $action->handle($this->foreign, ['address' => 'X'], $this->staff, true))->toThrow(AuthorizationException::class);
    expect(fn () => $action->handle($this->patient, ['address' => 'X'], $this->staff))->toThrow(AuthorizationException::class);
    expect($this->patient->refresh()->address)->toBe('Jalan Fiktif 1')->and($this->foreign->refresh()->address)->toBe('Alamat asing');
    $this->assertDatabaseCount('activity_log', 0);

    $action->handle($this->patient, ['address' => 'Alamat Action'], $this->staff, true);
    expect(Activity::query()->sole()->description)->toBe('update_patient_identity');
});

it('D-132: Action membaca ulang pasien terkunci sehingga model lama tidak mempertahankan akses', function () {
    $stale = $this->patient;
    $this->doctor->update(['is_active' => false]);
    expect(fn () => app(UpdatePatientIdentity::class)->handle($stale, ['address' => 'Setelah akses hilang'], $this->staff, true))
        ->toThrow(AuthorizationException::class);
    expect($this->patient->refresh()->address)->toBe('Jalan Fiktif 1');
});

it('D-132: kegagalan audit membatalkan perubahan pasien', function () {
    Event::listen('eloquent.creating: '.Activity::class, fn () => throw new RuntimeException('Pencatatan gagal'));
    expect(fn () => app(UpdatePatientIdentity::class)->handle($this->patient, ['address' => 'Tidak boleh tersimpan'], $this->staff, true))
        ->toThrow(RuntimeException::class);
    expect($this->patient->refresh()->address)->toBe('Jalan Fiktif 1');
    $this->assertDatabaseCount('activity_log', 0);
});

/*
| PK-21: petugas mengubah nomor HP anggota keluarga. Harapan dari domains/01-auth-account/spec.md §HP anggota dan penerima pemberitahuan
| (D-453, D-480), D-659, D-667, D-668 (audit hanya penanda phone_changed, nomor tidak disimpan).
*/

const STAFF_PHONE_FORMAT_TEXT = 'Nomor HP tidak valid. Contoh: 0812 3456 7890.';

/** Isi audit tanpa nomor mana pun yang pernah dipakai di test HP. */
function expectNoPhoneInAudit(Activity $audit, array $numbers): void
{
    $properties = json_encode($audit->properties);
    foreach ($numbers as $number) {
        expect($properties)->not->toContain($number);
    }
}

it('PK-21, H6, D-659: petugas mengisi, mengganti, dan mengosongkan HP anggota dengan bentuk apa pun yang dikenali', function () {
    $route = route('staff.patients.update', $this->patient);
    $this->actingAs($this->staff);

    $this->patch($route, ['phone' => '0812-1111-2222'])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->phone)->toBe('6281211112222');
    $this->patch($route, ['phone' => '+62 813 3333 4444'])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->phone)->toBe('6281333334444');
    $this->patch($route, ['phone' => ''])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->phone)->toBeNull();
    $this->patch($route, ['phone' => '81211112222'])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->phone)->toBe('6281211112222');
    $this->patch($route, ['phone' => null])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->phone)->toBeNull();
});

it('PK-21, H3, H6: HP tidak sah ditolak petugas tanpa mengubah kolom dan tanpa audit', function (mixed $phone, string $message) {
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patchJson(route('staff.patients.update', $this->patient), ['phone' => $phone, 'address' => 'Tidak tersimpan'])
        ->assertUnprocessable()->assertJsonValidationErrors(['phone' => $message]);
    expect($this->patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'format salah' => ['abc', STAFF_PHONE_FORMAT_TEXT], 'terlalu pendek' => ['0812', STAFF_PHONE_FORMAT_TEXT],
    'bukan teks' => [1234567890, 'Nomor HP harus berupa teks.'], 'larik' => [['0812'], 'Nomor HP harus berupa teks.'],
]);

it('PK-21, H6a, D-668: tiap pengisian, penggantian, dan pengosongan HP menulis satu catatan phone_changed tanpa nomor', function () {
    $route = route('staff.patients.update', $this->patient);
    $numbers = ['6281234567890', '081234567890', '81234567890', '6281211112222', '081211112222', '0812-1111-2222', '81211112222'];
    $this->actingAs($this->staff);

    foreach ([['0812-1111-2222', 1], ['', 2], ['81211112222', 3]] as [$typed, $count]) {
        $this->patch($route, ['phone' => $typed])->assertSessionHasNoErrors();
        expect(Activity::query()->count())->toBe($count);
        $audit = Activity::query()->latest('id')->firstOrFail();
        expect($audit->description)->toBe('update_patient_identity')->and($audit->properties->all())
            ->toEqual(['before' => [], 'after' => [], 'phone_changed' => true]);
        expectNoPhoneInAudit($audit, $numbers);
    }
});

it('PK-21, H6b, D-668: HP dan alamat berubah bersama menulis satu catatan, before dan after hanya alamat', function () {
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $this->patient), ['phone' => '0812 1111 2222', 'address' => 'Jalan Baru 9'])
        ->assertSessionHasNoErrors();
    $audit = Activity::query()->sole();
    expect($audit->properties->all())->toEqual([
        'before' => ['address' => 'Jalan Fiktif 1'], 'after' => ['address' => 'Jalan Baru 9'], 'phone_changed' => true,
    ]);
    expectNoPhoneInAudit($audit, ['6281234567890', '6281211112222', '081211112222']);
});

it('PK-21, H6c, D-668: nomor sama dengan format berbeda tidak membuat catatan, hanya alamat berubah tanpa kunci phone_changed', function () {
    $route = route('staff.patients.update', $this->patient);
    $before = $this->patient->refresh()->getRawOriginal();
    $this->actingAs($this->staff)->patch($route, ['phone' => '0812 3456 7890'])->assertSessionHasNoErrors();
    expect($this->patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $this->patch($route, ['phone' => '+62 812-3456-7890', 'address' => 'Alamat tanpa ganti HP'])->assertSessionHasNoErrors();
    $audit = Activity::query()->sole();
    expect($audit->properties->all())->toEqual(['before' => ['address' => 'Jalan Fiktif 1'], 'after' => ['address' => 'Alamat tanpa ganti HP']])
        ->and($audit->properties->has('phone_changed'))->toBeFalse();
});

it('PK-21, H7, D-667: HP untuk Diri sendiri dan pasien tanpa akun diabaikan tanpa catatan phone_changed', function (string $kind) {
    if ($kind === 'diri sendiri') {
        $owner = User::factory()->patientWithSelfProfile()->create();
        $target = Patient::query()->where('account_user_id', $owner->id)->sole();
    } else {
        $target = Patient::factory()->create(['phone' => '6281399991111']);
    }
    Appointment::factory()->create(['patient_id' => $target->id, 'appointment_session_id' => $this->session->id]);
    $phoneBefore = $target->refresh()->phone;
    $this->actingAs($this->staff)->patch(route('staff.patients.update', $target), ['phone' => '0812 1111 2222', 'address' => 'Alamat target'])
        ->assertSessionHasNoErrors();
    expect($target->refresh()->phone)->toBe($phoneBefore)->and($target->address)->toBe('Alamat target');
    $audit = Activity::query()->sole();
    expect($audit->properties->has('phone_changed'))->toBeFalse()->and($audit->properties->all())
        ->toEqual(['before' => ['address' => null], 'after' => ['address' => 'Alamat target']]);
})->with(['diri sendiri', 'tanpa akun']);

it('PK-21, H8, D-667: staf tanpa hak mengirim HP rusak untuk pasien asing tetap 403 atau 404 tanpa perubahan', function (string $case) {
    $before = $this->foreign->refresh()->getRawOriginal();
    $actor = $case === 'praktik asing' ? $this->staff : User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $response = $this->actingAs($actor)->patchJson(route('staff.patients.update', $this->foreign), ['phone' => 'abc']);
    $case === 'praktik asing' ? $response->assertNotFound() : $response->assertForbidden();
    expect($this->foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['praktik asing', 'tanpa hak petugas']);
