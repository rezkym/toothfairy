<?php

use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->practice->branch_id]);
    $this->owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890', 'nik' => '1234567890123456',
        'medical_record_number' => 'RM-2036-00001', 'address' => 'Jalan Fiktif 1', 'birth_date' => '1990-01-02', 'gender' => 'female',
        'account_user_id' => $this->owner->id, 'relationship_to_account' => FamilyRelationship::Child]);
    $this->foreign = Patient::factory()->create(['name' => 'Pasien Praktik Asing', 'nik' => '6543210987654321']);
    Appointment::factory()->create(['patient_id' => $this->foreign->id, 'appointment_session_id' => AppointmentSession::factory()->create()->id]);
});

it('D-132: pasien pernah terdaftar di praktik operable status apa pun dapat dibuka dengan whitelist detail', function (AppointmentStatus $status) {
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id, 'status' => $status]);
    $this->actingAs($this->staff)->get(route('staff.patients.show', $this->patient))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/patients/show')
            ->where('patient', [
                'id' => $this->patient->id, 'name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001', 'phone' => '6281234567890',
                'account_user_id' => $this->owner->id, 'relationship_to_account' => 'child', 'relationship_label' => 'Anak',
                'account_name' => 'Budi Pemilik Akun', 'account_phone' => '6281399990000',
                'nik' => '1234567890123456', 'birth_date' => '1990-01-02', 'gender' => 'female', 'gender_label' => 'Perempuan',
                'address' => 'Jalan Fiktif 1',
            ])->where('genders', [['value' => 'male', 'label' => 'Laki-laki'], ['value' => 'female', 'label' => 'Perempuan']]));
})->with([AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Cancelled, AppointmentStatus::Completed]);

it('D-132: identitas opsional kosong dan pasien tanpa akun mengirim null', function () {
    $offline = Patient::factory()->create(['name' => 'Pasien Offline', 'created_by_user_id' => $this->staff->id]);
    $this->actingAs($this->staff)->get(route('staff.patients.show', $offline))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('patient.nik', null)->where('patient.birth_date', null)
            ->where('patient.gender', null)->where('patient.gender_label', null)->where('patient.address', null)
            ->where('patient.account_user_id', null)->where('patient.relationship_to_account', null)
            ->where('patient.relationship_label', null)->where('patient.account_name', null)->where('patient.account_phone', null));
});

it('D-132: respons tidak memuat pembuat timestamp catatan internal atau data klinis', function () {
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    $patient = $this->actingAs($this->staff)->get(route('staff.patients.show', $this->patient))->inertiaProps('patient');
    expect(array_keys($patient))->not->toContain('created_by_user_id')->not->toContain('internal_note')
        ->not->toContain('created_at')->not->toContain('updated_at');
});

it('D-132: pasien yang dibuat petugas itu dapat dibuka walau belum pernah terdaftar', function () {
    $this->patient->update(['created_by_user_id' => $this->staff->id]);
    $this->actingAs($this->staff)->get(route('staff.patients.show', $this->patient))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('patient.id', $this->patient->id));
});

it('D-132: pasien global di luar aturan detail 404 tanpa membocorkan identitas', function (string $case) {
    $target = match ($case) {
        'tanpa riwayat' => $this->patient,
        'praktik asing' => $this->foreign,
        'dibuat petugas lain' => tap($this->patient)->update(['created_by_user_id' => User::factory()->create()->id]),
    };
    $this->actingAs($this->staff)->get(route('staff.patients.show', $target))->assertNotFound()
        ->assertDontSee($target->name)->assertDontSee($target->nik)->assertDontSee($target->phone);
})->with(['tanpa riwayat', 'praktik asing', 'dibuat petugas lain']);

it('D-132: ID tidak ditemukan 404', function () {
    $this->actingAs($this->staff)->get(route('staff.patients.show', $this->patient->id + 1000))->assertNotFound();
});

it('D-132: praktik dokter cabang atau pasangan nonaktif menutup detail kecuali pasien buatan petugas', function (string $inactive) {
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    $this->actingAs($this->staff)->get(route('staff.patients.show', $this->patient))->assertOk();
    match ($inactive) {
        'dokter' => $this->doctor->update(['is_active' => false]),
        'cabang' => $this->practice->branch->update(['is_active' => false]),
        'praktik' => $this->practice->update(['is_active' => false]),
    };
    $this->get(route('staff.patients.show', $this->patient))->assertNotFound();
    $this->patient->update(['created_by_user_id' => $this->staff->id]);
    $this->get(route('staff.patients.show', $this->patient))->assertOk();
})->with(['dokter', 'cabang', 'praktik']);

it('D-132: asisten membuka pasien praktiknya dan pencabutan assignment menutup detail segera', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    $this->actingAs($assistant)->get(route('staff.patients.show', $this->patient))->assertOk();
    $this->get(route('staff.patients.show', $this->foreign))->assertNotFound();

    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    // Tetap lolos gerbang onboarding agar penolakan berasal dari scope praktik.
    $other = DoctorBranch::factory()->create();
    $other->doctor->update(['is_active' => false]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $other->doctor_id,
        'branch_id' => $other->branch_id, 'status' => AssignmentStatus::Active]);
    $this->get(route('staff.patients.show', $this->patient))->assertNotFound();
});

it('D-132: Superadmin berizin membuka semua pasien tanpa syarat praktik', function () {
    DoctorBranch::query()->delete();
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ([$this->patient, $this->foreign] as $patient) {
        $this->actingAs($admin)->get(route('staff.patients.show', $patient))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('patient.id', $patient->id));
    }
    $this->get(route('staff.patients.show', $this->patient->id + 1000))->assertNotFound();
});

it('D-132: tanpa patients.manage 403 pada detail termasuk Superadmin pasien dan admin', function (string $role) {
    if ($role === 'superadmin') {
        Role::findByName('superadmin')->revokePermissionTo('patients.manage');
    }
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    $this->actingAs($user)->get(route('staff.patients.show', $this->patient))->assertForbidden();
})->with(['superadmin', 'patient', 'admin']);

it('D-132: pemilik akun pasien tidak dapat memakai halaman petugas untuk pasiennya sendiri', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($owner)->get(route('staff.patients.show', Patient::query()->where('account_user_id', $owner->id)->sole()))->assertForbidden();
});

it('AUTH-14, D-24, D-204, D-205: prop can_reset_password ikut PatientPolicy::resetPasswordForStaff — berakun true, tanpa akun false, akun sendiri false, akun staf hanya Superadmin', function () {
    $inScope = function (?User $owner): Patient {
        $patient = Patient::factory()->create(['account_user_id' => $owner?->id, 'relationship_to_account' => $owner === null ? null : 'self']);
        Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $this->session->id]);

        return $patient;
    };
    $canReset = fn (User $actor, Patient $patient): mixed => $this->actingAs($actor)
        ->get(route('staff.patients.show', $patient))->assertOk()->inertiaProps('can_reset_password');

    $this->owner->assignRole('patient');
    $staffOwner = User::factory()->create();
    $staffOwner->assignRole('assistant');
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');

    expect($canReset($this->staff, $inScope($this->owner)))->toBeTrue()
        ->and($canReset($this->staff, $inScope(null)))->toBeFalse()
        ->and($canReset($this->staff, $inScope($this->staff)))->toBeFalse()
        ->and($canReset($this->staff, $staffPatient = $inScope($staffOwner)))->toBeFalse()
        ->and($canReset($superadmin, $staffPatient))->toBeTrue();
});
