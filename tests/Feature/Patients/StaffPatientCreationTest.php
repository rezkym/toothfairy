<?php

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Actions\Patients\CreateTemporaryAccount;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

function createStaffPatientForTest(string $path, User $actor, AppointmentSession $session, User $owner): User|Patient
{
    $attributes = ['name' => 'Pasien Petugas Fiktif', 'phone' => '0812 4000 9876'];

    return match ($path) {
        'sementara' => app(CreateTemporaryAccount::class)->handle($attributes, $actor, $session),
        'offline' => app(CreatePatient::class)->handle($attributes, $actor, $session),
        'keluarga' => app(AddFamilyMember::class)->handle($owner, $attributes, $actor, $session),
    };
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2036, 11, 11)->setTime(10, 0));
    $this->staff = User::factory()->doctor()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->branch = Branch::query()->findOrFail($practice->branch_id);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
});

it('AUTH-08, D-127: offline wajib nama HP dengan normalisasi tanpa auto-link dan hanya identitas yang diizinkan', function () {
    $patient = app(CreatePatient::class)->handle([
        'name' => 'Pasien Offline', 'phone' => $this->owner->phone,
        'account_user_id' => $this->owner->id, 'relationship_to_account' => 'self',
        'created_by_user_id' => $this->owner->id, 'medical_record_number' => 'RM-2000-99999',
        'nik' => '0012345678901234', 'birth_date' => '2012-02-29', 'gender' => 'female', 'address' => 'Alamat fiktif',
    ], $this->staff, $this->session);
    $second = app(CreatePatient::class)->handle(['name' => 'Offline Kedua', 'phone' => '0812 4000-9876'], $this->staff, $this->session);
    $third = app(CreatePatient::class)->handle(['name' => 'Offline Ketiga', 'phone' => '+62 (812) 4000 9876'], $this->staff, $this->session);

    expect($patient->account_user_id)->toBeNull()->and($patient->relationship_to_account)->toBeNull()
        ->and($patient->created_by_user_id)->toBe($this->staff->id)->and($patient->phone)->toBe($this->owner->phone)
        ->and($patient->nik)->toBe('0012345678901234')->and($patient->birth_date->format('Y-m-d'))->toBe('2012-02-29')
        ->and($patient->gender)->toBe(Gender::Female)->and($patient->address)->toBe('Alamat fiktif')
        ->and($patient->medical_record_number)->toBe('RM-2036-00002')
        ->and($second->phone)->toBe('6281240009876')->and($third->phone)->toBe($second->phone)
        ->and($third->medical_record_number)->not->toBe($second->medical_record_number);
    $this->assertDatabaseCount('activity_log', 0);
});

it('AUTH-09, D-127: keluarga petugas memakai akun eksplisit tanpa mengubah credential sesi atau consent akun', function (mixed $relationship) {
    $before = $this->owner->refresh()->getRawOriginal();
    DB::table('sessions')->insert(['id' => 'sesi-pemilik', 'user_id' => $this->owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $consents = DB::table('consents')->get()->toJson();
    $member = app(AddFamilyMember::class)->handle($this->owner, [
        'name' => 'Anak Fiktif', 'relationship_to_account' => $relationship,
        'phone' => '0812 4000 9876', 'account_user_id' => $this->staff->id, 'created_by_user_id' => $this->owner->id,
        'medical_record_number' => 'RM-2000-99999', 'password' => 'PasswordSisipan',
        'nik' => '0012345678901234', 'birth_date' => '2012-02-29', 'gender' => 'male', 'address' => 'Alamat fiktif',
    ], $this->staff, $this->session);
    expect($member->account_user_id)->toBe($this->owner->id)->and($member->created_by_user_id)->toBe($this->staff->id)
        ->and($member->phone)->toBeNull()->and($member->relationship_to_account)->toBe(FamilyRelationship::from($relationship ?: 'other'))
        ->and($member->nik)->toBe('0012345678901234')->and($member->gender)->toBe(Gender::Male)
        ->and($member->birth_date->format('Y-m-d'))->toBe('2012-02-29')->and($member->address)->toBe('Alamat fiktif')
        ->and($member->medical_record_number)->toBe('RM-2036-00002')
        ->and($this->owner->fresh()->getRawOriginal())->toBe($before)
        ->and(DB::table('consents')->get()->toJson())->toBe($consents);
    $this->assertDatabaseHas('sessions', ['id' => 'sesi-pemilik', 'user_id' => $this->owner->id]);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['child', 'spouse', 'parent', 'other', null, '']);

it('AUTH-08/09, D-127: jalur petugas menolak identitas tidak valid tanpa menambah pasien atau nomor', function (string $path, string $field, mixed $value) {
    $count = Patient::query()->count();
    $sequence = DB::table('number_sequences')->get()->toJson();
    $attributes = ['name' => 'Pasien Baru', 'phone' => '0812 4000 9876', $field => $value];
    try {
        if ($path === 'offline') {
            app(CreatePatient::class)->handle($attributes, $this->staff, $this->session);
        } else {
            app(AddFamilyMember::class)->handle($this->owner, $attributes, $this->staff, $this->session);
        }
        $this->fail('Identitas tidak valid harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
    $this->assertDatabaseCount('patients', $count);
    expect(DB::table('number_sequences')->get()->toJson())->toBe($sequence);
})->with(['offline', 'keluarga'])->with([
    'nama kosong' => ['name', ''], 'nama panjang' => ['name', str_repeat('a', 151)],
    'NIK pendek' => ['nik', '1234'], 'NIK bukan teks' => ['nik', 1234567890123456],
    'tanggal tidak sah' => ['birth_date', '2011-02-29'], 'gender asing' => ['gender', 'other'], 'alamat bukan teks' => ['address', []],
]);

it('AUTH-08, D-127: offline menolak HP absen kosong atau invalid', function (array $attributes) {
    expect(fn () => app(CreatePatient::class)->handle(['name' => 'Offline', ...$attributes], $this->staff, $this->session))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('patients', 1);
})->with([
    'absen' => [[]], 'null' => [['phone' => null]], 'kosong' => [['phone' => '']],
    'bukan teks' => [['phone' => []]], 'format salah' => [['phone' => 'abc']],
]);

it('AUTH-09, D-127: keluarga petugas menolak hubungan self atau asing', function (mixed $relationship) {
    expect(fn () => app(AddFamilyMember::class)->handle($this->owner, [
        'name' => 'Anggota Baru', 'relationship_to_account' => $relationship,
    ], $this->staff, $this->session))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('patients', 1);
})->with(['self', 'sibling', [['child']]]);

it('ACCESS-07, D-127: pasien dan akun tanpa patients.manage termasuk Superadmin ditolak 403', function (string $path, string $role) {
    $actor = $role === 'doctor' ? $this->staff : User::factory()->create();
    $actor->syncRoles([$role]);
    Role::findByName($role)->revokePermissionTo('patients.manage');
    try {
        createStaffPatientForTest($path, $actor, $this->session, $this->owner);
        $this->fail('Tanpa izin harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->not->toBe(404);
    }
    $this->assertDatabaseCount('patients', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['sementara', 'offline', 'keluarga'])->with(['patient', 'doctor', 'superadmin']);

it('ACCESS-07, D-127: asisten aktif boleh membuat dan model sesi lama tidak mempertahankan scope yang berubah', function (string $path, string $scope) {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    $this->session->load('doctor', 'branch');
    if ($scope === 'aktif') {
        expect(createStaffPatientForTest($path, $assistant, $this->session, $this->owner))->toBeInstanceOf($path === 'sementara' ? User::class : Patient::class);

        return;
    }
    match ($scope) {
        'cabang lain' => AppointmentSession::query()->whereKey($this->session->id)->update(['branch_id' => Branch::factory()->create()->id]),
        'dokter lain' => AppointmentSession::query()->whereKey($this->session->id)->update(['doctor_id' => Doctor::factory()->create()->id]),
        'dicabut' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'revoked']),
        'pending' => DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'pending_configuration']),
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
        'pasangan nonaktif' => DoctorBranch::query()->where('doctor_id', $this->doctor->id)->where('branch_id', $this->branch->id)->update(['is_active' => false]),
    };
    try {
        createStaffPatientForTest($path, $assistant, $this->session, $this->owner);
        $this->fail('Di luar scope harus 404.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    $this->assertDatabaseCount('patients', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['sementara', 'offline', 'keluarga'])->with(['aktif', 'cabang lain', 'dokter lain', 'dicabut', 'pending', 'dokter nonaktif', 'cabang nonaktif', 'pasangan nonaktif']);

it('D-127: izin akun pasien terpisah dari appointments.manage dan Superadmin dapat memakai praktik nonaktif', function (string $path) {
    $actor = User::factory()->create();
    $actor->assignRole('superadmin');
    Role::findByName('superadmin')->revokePermissionTo('appointments.manage');
    $this->doctor->update(['is_active' => false]);
    $this->branch->update(['is_active' => false]);
    expect(createStaffPatientForTest($path, $actor, $this->session, $this->owner))->toBeInstanceOf($path === 'sementara' ? User::class : Patient::class);
})->with(['sementara', 'offline', 'keluarga']);

it('D-127: ID sesi hilang ditolak pada seluruh jalur', function (string $path) {
    $this->session->id = 999999;
    expect(fn () => createStaffPatientForTest($path, $this->staff, $this->session, $this->owner))->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseCount('patients', 1);
})->with(['sementara', 'offline', 'keluarga']);

it('D-127: target keluarga dibaca ulang dan wajib akun patient aktif', function (string $target) {
    match ($target) {
        'nonaktif' => User::query()->whereKey($this->owner->id)->update(['account_status' => AccountStatus::Inactive]),
        'bukan pasien' => User::query()->findOrFail($this->owner->id)->syncRoles(['doctor']),
        'hilang' => $this->owner->id = 999999,
    };
    try {
        app(AddFamilyMember::class)->handle($this->owner, ['name' => 'Anggota Baru'], $this->staff, $this->session);
        $this->fail('Target tidak sah harus 404.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    } catch (ModelNotFoundException $exception) {
        expect($target)->toBe('hilang');
    }
    $this->assertDatabaseCount('patients', 1);
})->with(['nonaktif', 'bukan pasien', 'hilang']);

it('D-127: pasangan actor dan sesi tidak lengkap tidak boleh jatuh ke primitive internal', function (string $path, bool $hasActor) {
    expect(fn () => $path === 'offline'
        ? app(CreatePatient::class)->handle(['name' => 'Pasien', 'phone' => '0812 4000 9876'], $hasActor ? $this->staff : null, $hasActor ? null : $this->session)
        : app(AddFamilyMember::class)->handle($this->owner, ['name' => 'Pasien'], $hasActor ? $this->staff : null, $hasActor ? null : $this->session)
    )->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('patients', 1);
})->with(['offline', 'keluarga'])->with([true, false]);

it('AUTH-08/09, D-127: kegagalan insert offline atau keluarga mengembalikan reservasi nomor', function (string $path) {
    $sequence = DB::table('number_sequences')->get()->toJson();
    $event = 'eloquent.created: '.Patient::class;
    Event::listen($event, fn () => throw new RuntimeException('Pasien gagal disimpan.'));
    try {
        expect(fn () => createStaffPatientForTest($path, $this->staff, $this->session, $this->owner))
            ->toThrow(RuntimeException::class, 'Pasien gagal disimpan.');
    } finally {
        Event::forget($event);
    }
    $this->assertDatabaseCount('patients', 1);
    expect(DB::table('number_sequences')->get()->toJson())->toBe($sequence);
})->with(['offline', 'keluarga']);
