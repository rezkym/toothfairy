<?php

use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->practice->branch_id]);
    $this->owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890', 'nik' => '1234567890123456',
        'medical_record_number' => 'RM-2036-00001', 'address' => 'Alamat privat', 'birth_date' => '1990-01-02', 'gender' => 'female',
        'account_user_id' => $this->owner->id, 'relationship_to_account' => FamilyRelationship::Child]);
});

function appointStaffPatient(Patient $patient, AppointmentSession $session, AppointmentStatus $status = AppointmentStatus::Registered): Appointment
{
    return Appointment::factory()->create(['patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'status' => $status]);
}

function staffPatientSearch(mixed $test, string $q): TestResponse
{
    return $test->get(route('staff.patients.index', ['q' => $q]))->assertOk();
}

it('D-132: tamu harus login pada halaman pasien petugas', function (string $method, string $routeName) {
    $this->call($method, route($routeName, $this->patient))->assertRedirect(route('login'));
})->with([['GET', 'staff.patients.index'], ['GET', 'staff.patients.show'], ['PATCH', 'staff.patients.update']]);

it('D-62/64/132: gerbang password dan consent tetap berlaku', function (string $gate, string $method, string $routeName) {
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->call($method, route($routeName, $this->patient))
        ->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent'])->with([['GET', 'staff.patients.index'], ['GET', 'staff.patients.show'], ['PATCH', 'staff.patients.update']]);

it('D-132, domains/02-access-organization/spec.md §6.3: tanpa patients.manage 403 termasuk Superadmin dan role pasien atau admin', function (string $role, string $routeName) {
    if ($role === 'superadmin') {
        Role::findByName('superadmin')->revokePermissionTo('patients.manage');
    }
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    $this->actingAs($user)->get(route($routeName, ['q' => 'Siti']))->assertForbidden();
})->with(['superadmin', 'patient', 'admin'])->with(['staff.patients.index']);

it('D-132: pencarian global menemukan nama HP No. RM NIK dan HP pemilik akun dengan whitelist identitas saja', function (string $q) {
    $this->actingAs($this->staff);
    staffPatientSearch($this, $q)->assertInertia(fn (Assert $page) => $page->component('staff/patients/index')
        ->where('filters', ['q' => $q])->has('patients.data', 1)
        ->where('patients.data.0', [
            'id' => $this->patient->id, 'name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-00001', 'phone' => '6281234567890',
            'account_user_id' => $this->owner->id, 'relationship_to_account' => 'child', 'relationship_label' => 'Anak',
            'account_name' => 'Budi Pemilik Akun', 'account_phone' => '6281399990000', 'can_view_detail' => false, 'last_visit' => null,
        ]));
})->with(['Siti Ami', 'siti', '081234567890', '+62 812-3456-7890', 'RM-2036-00001', '1234567890123456', '0813 9999 0000']);

it('D-132: respons tidak memuat NIK tanggal lahir jenis kelamin alamat atau data klinis', function () {
    $this->actingAs($this->staff);
    $content = staffPatientSearch($this, 'Siti')->getContent();
    expect($content)->not->toContain('1234567890123456')->not->toContain('Alamat privat')->not->toContain('1990-01-02')
        ->not->toContain('"nik"')->not->toContain('birth_date')->not->toContain('"gender"')->not->toContain('"address"')
        ->not->toContain('internal_note')->not->toContain('created_by');
});

it('D-132: pasien tanpa akun memberi semua field relasi akun null', function () {
    $offline = Patient::factory()->create(['name' => 'Pasien Offline Fiktif']);
    $this->actingAs($this->staff);
    staffPatientSearch($this, 'Offline Fiktif')->assertInertia(fn (Assert $page) => $page->where('patients.data.0.id', $offline->id)
        ->where('patients.data.0.account_user_id', null)->where('patients.data.0.relationship_to_account', null)
        ->where('patients.data.0.relationship_label', null)->where('patients.data.0.account_name', null)->where('patients.data.0.account_phone', null));
});

it('D-255: tanpa kata kunci daftar seluruh pasien klinik langsung dikirim dan kata pendek ditolak', function (array $query, bool $valid) {
    $this->actingAs($this->staff);
    $response = $this->get(route('staff.patients.index', $query));
    if ($valid) {
        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/patients/index')
            ->where('filters', ['q' => null])->where('patients.data.0.id', $this->patient->id)->where('patients.meta.total', 1));

        return;
    }
    $response->assertSessionHasErrors(['q' => 'Ketik minimal 2 huruf.']);
})->with([
    'tanpa query' => [[], true],
    'query kosong' => [['q' => ''], true],
    'satu huruf' => [['q' => 'S'], false],
]);

it('D-132: kata terlalu panjang atau bukan teks ditolak', function (mixed $q) {
    $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => $q]))->assertSessionHasErrors('q');
})->with([str_repeat('a', 151), [['x']]]);

it('D-132: karakter wildcard LIKE dianggap teks biasa', function () {
    $this->actingAs($this->staff);
    foreach (['S%i', 'Si_i', '%%'] as $q) {
        staffPatientSearch($this, $q)->assertInertia(fn (Assert $page) => $page->where('patients.data', []));
    }
});

it('D-255, D-286: hasil cari berpaginasi 10 per halaman, urut nama lalu id, halaman kedua memuat sisanya', function () {
    foreach (range(1, ListPagination::PER_PAGE + 2) as $number) {
        Patient::factory()->create(['name' => 'Anggota Uji '.str_pad((string) (ListPagination::PER_PAGE + 3 - $number), 2, '0', STR_PAD_LEFT)]);
    }
    $this->actingAs($this->staff);
    $expected = fn (int $from, int $to): array => array_map(fn (int $n): string => 'Anggota Uji '.str_pad((string) $n, 2, '0', STR_PAD_LEFT), range($from, $to));

    $first = $this->get(route('staff.patients.index', ['q' => 'Anggota Uji']))->assertOk();
    expect(array_column($first->inertiaProps('patients.data'), 'name'))->toBe($expected(1, ListPagination::PER_PAGE))
        ->and($first->inertiaProps('patients.meta.total'))->toBe(ListPagination::PER_PAGE + 2)
        ->and($first->inertiaProps('patients.meta.last_page'))->toBe(2)
        ->and($first->inertiaProps('patients.links.next'))->toContain('page=2')->toContain('q=Anggota');

    $second = $this->get(route('staff.patients.index', ['q' => 'Anggota Uji', 'page' => 2]))->assertOk();
    expect(array_column($second->inertiaProps('patients.data'), 'name'))->toBe($expected(ListPagination::PER_PAGE + 1, ListPagination::PER_PAGE + 2));
});

it('D-132: can_view_detail benar bagi pasien pernah terdaftar di praktik operable status apa pun dan pasien buatan petugas', function () {
    $registered = Patient::factory()->create(['name' => 'Uji Terdaftar']);
    $cancelled = Patient::factory()->create(['name' => 'Uji Dibatalkan']);
    $created = Patient::factory()->create(['name' => 'Uji Buatan Petugas', 'created_by_user_id' => $this->staff->id]);
    $foreign = Patient::factory()->create(['name' => 'Uji Praktik Asing']);
    $otherCreator = Patient::factory()->create(['name' => 'Uji Buatan Lain', 'created_by_user_id' => User::factory()->create()->id]);
    $none = Patient::factory()->create(['name' => 'Uji Tanpa Riwayat']);
    appointStaffPatient($registered, $this->session);
    appointStaffPatient($cancelled, $this->session, AppointmentStatus::Cancelled);
    appointStaffPatient($foreign, AppointmentSession::factory()->create());

    $this->actingAs($this->staff);
    $rows = collect(staffPatientSearch($this, 'Uji ')->inertiaProps('patients.data'))->pluck('can_view_detail', 'name')->all();
    expect($rows)->toBe([
        'Uji Buatan Lain' => false, 'Uji Buatan Petugas' => true, 'Uji Dibatalkan' => true,
        'Uji Praktik Asing' => false, 'Uji Tanpa Riwayat' => false, 'Uji Terdaftar' => true,
    ]);
});

it('D-132: Superadmin berizin mencari global dan semua can_view_detail benar', function () {
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($admin);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->where('patients.data.0.id', $this->patient->id)
        ->where('patients.data.0.can_view_detail', true));
});

it('D-132: tanpa praktik operable hasil kosong untuk dokter nonaktif asisten tercabut dan Superadmin tanpa praktik', function (string $case) {
    $this->actingAs($this->staff);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->has('patients.data', 1));
    match ($case) {
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
        'cabang nonaktif' => $this->practice->branch->update(['is_active' => false]),
        'praktik nonaktif' => $this->practice->update(['is_active' => false]),
    };
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->where('patients.data', []));
})->with(['dokter nonaktif', 'cabang nonaktif', 'praktik nonaktif']);

it('D-132: Superadmin tanpa satu pun praktik mendapat hasil kosong', function () {
    DoctorBranch::query()->delete();
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($admin);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->where('patients.data', []));
});

it('D-132: asisten mencari global dan pencabutan assignment menutup direktori segera', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->practice->branch)->withCurrentConsent()->create();
    appointStaffPatient($this->patient, $this->session);
    $this->actingAs($assistant);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->has('patients.data', 1)->where('patients.data.0.can_view_detail', true));

    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    // Tetap lolos gerbang onboarding agar hasil kosong berasal dari scope praktik.
    $foreign = DoctorBranch::factory()->create();
    $foreign->doctor->update(['is_active' => false]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $foreign->doctor_id,
        'branch_id' => $foreign->branch_id, 'status' => AssignmentStatus::Active]);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->where('patients.data', []));
});

it('D-132: cakupan praktik memakai patients.manage sehingga dokter tanpa appointments.manage tetap mencari dan membuka detail', function () {
    appointStaffPatient($this->patient, $this->session);
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');
    $this->actingAs($this->staff);
    staffPatientSearch($this, 'Siti')->assertInertia(fn (Assert $page) => $page->has('patients.data', 1)->where('patients.data.0.can_view_detail', true));
    $this->get(route('staff.patients.show', $this->patient))->assertOk();
});

it('D-132: tanpa patients.manage dokter tidak lagi melihat direktori dan pasien buatannya', function () {
    Role::findByName('doctor')->revokePermissionTo('patients.manage');
    $this->actingAs($this->staff)->get(route('staff.patients.index', ['q' => 'Siti']))->assertForbidden();
});
