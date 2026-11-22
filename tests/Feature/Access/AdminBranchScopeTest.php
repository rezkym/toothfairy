<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Lingkup praktik Admin cabang (MT-T10.1-03). Harapan dari D-242 butir 1–2 dan D-244 butir 4: Admin ber-cabang beroperasi hanya
| pada praktik (dokter × cabang) aktif di cabang miliknya, lewat `User::canOperatePractice` dan `DoctorBranch::scopeOperableBy`;
| turunannya ikut; aturan "dokter harus aktif kecuali Superadmin" tetap; Admin tanpa cabang tidak berwenang (ACCESS-09);
| area klinis tetap tertutup. Fixture: cabang A dan B, satu dokter per cabang, data masing-masing.
*/

beforeEach(function () {
    $this->branchA = Branch::factory()->create();
    $this->branchB = Branch::factory()->create();
    $this->doctorA = Doctor::factory()->create();
    $this->doctorB = Doctor::factory()->create();
    $this->practiceA = DoctorBranch::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    $this->practiceB = DoctorBranch::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $this->sessionA = AppointmentSession::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);
    $this->sessionB = AppointmentSession::factory()->create(['doctor_id' => $this->doctorB->id, 'branch_id' => $this->branchB->id]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->branchA)->create();
    $this->adminAB = User::factory()->withCurrentConsent()->adminOf($this->branchA, $this->branchB)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->makeAppointment = fn (AppointmentSession $session, array $attributes = [], string $state = 'registered'): Appointment => Appointment::factory()
        ->{$state}()->for(Patient::factory()->state(['name' => 'Pasien '.fake()->unique()->lexify('??????')]))->create(['appointment_session_id' => $session->id, ...$attributes]);
});

// ---------------------------------------------------------------- canOperatePractice

it('ACCESS-07, D-244 (4): Admin ber-cabang boleh mengoperasikan praktik aktif di cabangnya saja', function () {
    expect($this->adminA->canOperatePractice($this->doctorA, $this->branchA))->toBeTrue()
        ->and($this->adminA->canOperatePractice($this->doctorB, $this->branchB))->toBeFalse()
        ->and($this->adminA->canOperatePractice($this->doctorA, $this->branchB))->toBeFalse()
        ->and($this->adminAB->canOperatePractice($this->doctorA, $this->branchA))->toBeTrue()
        ->and($this->adminAB->canOperatePractice($this->doctorB, $this->branchB))->toBeTrue();
});

it('ACCESS-07, D-244 (4): Admin ber-cabang ditolak untuk cabang nonaktif dan pasangan dokter–cabang nonaktif', function (string $kind) {
    match ($kind) {
        'cabang nonaktif' => $this->branchA->update(['is_active' => false]),
        'pasangan nonaktif' => $this->practiceA->update(['is_active' => false]),
        'pasangan dilepas' => $this->practiceA->delete(),
    };

    expect($this->adminA->canOperatePractice($this->doctorA, $this->branchA))->toBeFalse();
})->with(['cabang nonaktif', 'pasangan nonaktif', 'pasangan dilepas']);

it('ACCESS-09, D-244 (4): Admin tanpa cabang tidak boleh mengoperasikan praktik mana pun', function () {
    expect($this->adminNone->canOperatePractice($this->doctorA, $this->branchA))->toBeFalse()
        ->and($this->adminNone->canOperatePractice($this->doctorB, $this->branchB))->toBeFalse();
});

it('D-244 (4): Superadmin, dokter pemilik, dan asisten Active tidak berubah', function () {
    $superadmin = User::factory()->create()->assignRole('superadmin');
    $owner = User::factory()->create();
    $this->doctorA->update(['user_id' => $owner->id]);
    $owner->assignRole('doctor');
    $assistant = User::factory()->assistantOf($this->doctorA, $this->branchA)->create()->assignRole('assistant');

    expect($superadmin->canOperatePractice($this->doctorB, $this->branchB))->toBeTrue()
        ->and($owner->canOperatePractice($this->doctorA, $this->branchA))->toBeTrue()
        ->and($owner->canOperatePractice($this->doctorB, $this->branchB))->toBeFalse()
        ->and($assistant->canOperatePractice($this->doctorA, $this->branchA))->toBeTrue()
        ->and($assistant->canOperatePractice($this->doctorB, $this->branchB))->toBeFalse();
});

it('D-244 (4): dokter nonaktif — Admin cabang ditolak pada aksi persetujuan, Superadmin tetap boleh', function () {
    $appointment = ($this->makeAppointment)($this->sessionA, state: 'pendingApproval');
    $superadmin = User::factory()->create()->assignRole('superadmin');

    expect(Gate::forUser($this->adminA)->inspect('approve', $appointment)->allowed())->toBeTrue();
    $this->doctorA->update(['is_active' => false]);

    expect(Gate::forUser($this->adminA->fresh())->inspect('approve', $appointment->fresh())->status())->toBe(404)
        ->and(Gate::forUser($superadmin)->inspect('approve', $appointment->fresh())->allowed())->toBeTrue();
});

// ---------------------------------------------------------------- DoctorBranch::operableBy

it('D-244 (4): operableBy memberi Admin hanya praktik di cabangnya, gabungan untuk Admin multi-cabang', function () {
    $ids = fn (User $user, string $permission = 'schedules.manage'): array => DoctorBranch::query()->operableBy($user, $permission)->orderBy('id')->pluck('id')->all();

    expect($ids($this->adminA))->toBe([$this->practiceA->id])
        ->and($ids($this->adminAB))->toBe([$this->practiceA->id, $this->practiceB->id])
        ->and($ids($this->adminNone))->toBe([])
        ->and($ids($this->adminA, 'reports.view'))->toBe([$this->practiceA->id]);
});

it('D-244 (4): operableBy tidak memberi apa pun tanpa izin yang diminta (izin di luar paket Admin)', function (string $permission) {
    expect(DoctorBranch::query()->operableBy($this->adminA, $permission)->count())->toBe(0);
})->with(['whatsapp.manage', 'medical-records.view']); // MT-T10.4-03: users.manage kini bagian paket Admin // D-244 (2): branches.manage kini bagian paket Admin (MT-T10.4-01)

it('D-244 (4): operableBy menolak pasangan atau cabang atau dokter nonaktif untuk Admin, tidak untuk Superadmin', function (string $kind) {
    match ($kind) {
        'cabang nonaktif' => $this->branchA->update(['is_active' => false]),
        'pasangan nonaktif' => $this->practiceA->update(['is_active' => false]),
        'dokter nonaktif' => $this->doctorA->update(['is_active' => false]),
    };
    $superadmin = User::factory()->create()->assignRole('superadmin');

    expect(DoctorBranch::query()->operableBy($this->adminA)->count())->toBe(0)
        ->and(DoctorBranch::query()->operableBy($superadmin)->count())->toBe(2);
})->with(['cabang nonaktif', 'pasangan nonaktif', 'dokter nonaktif']);

// ---------------------------------------------------------------- turunan

it('D-244 (4): Appointment::operableBy dan Patient::visibleToStaff memberi Admin hanya data cabangnya', function () {
    $inA = ($this->makeAppointment)($this->sessionA);
    $inB = ($this->makeAppointment)($this->sessionB);

    expect(Appointment::query()->operableBy($this->adminA)->pluck('id')->all())->toBe([$inA->id])
        ->and(Appointment::query()->operableBy($this->adminAB)->orderBy('id')->pluck('id')->all())->toBe([$inA->id, $inB->id])
        ->and(Appointment::query()->operableBy($this->adminNone)->count())->toBe(0)
        ->and(Patient::query()->visibleToStaff($this->adminA)->pluck('id')->all())->toBe([$inA->patient_id])
        ->and(Patient::query()->visibleToStaff($this->adminNone)->count())->toBe(0);
});

it('D-244 (4): dashboard staf dan hitungan persetujuan memuat data cabang Admin saja', function () {
    ($this->makeAppointment)($this->sessionA, state: 'pendingApproval');
    ($this->makeAppointment)($this->sessionA, state: 'pendingApproval');
    ($this->makeAppointment)($this->sessionB, state: 'pendingApproval');

    $this->actingAs($this->adminA)->get(route('staff.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/dashboard')->where('pendingApprovalsCount', 2)->has('handledDoctors', 1));
    $this->actingAs($this->adminAB)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 3));
    $this->actingAs($this->adminNone)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsCount', 0));
});

it('D-244 (4): daftar persetujuan Admin hanya memuat pendaftaran cabangnya', function () {
    $inA = ($this->makeAppointment)($this->sessionA, state: 'pendingApproval');
    ($this->makeAppointment)($this->sessionB, state: 'pendingApproval');

    $this->actingAs($this->adminA)->get(route('staff.approvals.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('approvals.data', 1)->where('approvals.data.0.id', $inA->id)->has('doctors', 1));
});

it('D-244 (4): laporan operasional Admin hanya menghitung cabangnya', function () {
    $startsAt = '2036-11-10 02:00:00';
    foreach ([$this->sessionA, $this->sessionB] as $session) {
        $session->update(['starts_at' => $startsAt, 'ends_at' => '2036-11-10 03:00:00']);
        ($this->makeAppointment)($session, ['status' => AppointmentStatus::Completed]);
    }
    $filters = ['date_from' => '2036-11-10', 'date_to' => '2036-11-16', 'period' => 'week', 'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null];

    expect(app(BuildOperationalReport::class)->handle($filters, $this->adminA)['counts']['completed'])->toBe(1)
        ->and(app(BuildOperationalReport::class)->handle($filters, $this->adminAB)['counts']['completed'])->toBe(2)
        ->and(app(BuildOperationalReport::class)->handle($filters, $this->adminA)['can_view_treatments'])->toBeFalse();
});

// ---------------------------------------------------------------- IDOR: Admin cabang lain → 404

dataset('route aksi pendaftaran Admin', [
    'setujui' => ['POST', 'staff.appointments.approve', 'pendingApproval', []],
    'tolak' => ['POST', 'staff.appointments.reject', 'pendingApproval', ['rejection_reason' => 'Dokter berhalangan']],
    'batal petugas' => ['POST', 'staff.appointments.cancel', 'registered', ['cancellation_reason' => 'Dokter berhalangan']],
    'detail pendaftaran' => ['GET', 'staff.appointments.show', 'registered', []],
    'check-in' => ['POST', 'staff.appointments.check-in', 'registered', []],
    'panggil' => ['POST', 'staff.appointments.call', 'registered', []],
    'selesai' => ['POST', 'staff.appointments.complete', 'registered', []],
    'tidak hadir' => ['POST', 'staff.appointments.no-show', 'registered', []],
    'pulihkan' => ['POST', 'staff.appointments.restore', 'registered', []],
]);

it('TC-36, D-244 (4): Admin cabang sendiri tidak ditolak pada aksi pendaftaran yang sama (bukan 403/404)', function (string $method, string $routeName, string $state, array $payload) {
    $appointment = ($this->makeAppointment)($this->sessionA, state: $state);

    expect($this->actingAs($this->adminA)->json($method, route($routeName, $appointment), $payload)->status())->not->toBeIn([403, 404]);
})->with('route aksi pendaftaran Admin');

dataset('route sesi dan jadwal Admin', [
    'ubah sesi' => ['PATCH', 'staff.sessions.update', AppointmentSession::class, ['capacity' => 8]],
    'ubah jadwal rutin' => ['PATCH', 'staff.schedules.update', PracticeSchedule::class, ['is_active' => false]],
    'ubah pengecualian' => ['PATCH', 'staff.schedule-exceptions.update', ScheduleException::class, ['reason' => 'Sisipan']],
]);

it('TC-36, D-244 (4): Admin cabang sendiri tidak ditolak pada sesi, jadwal, dan pengecualian jadwal', function (string $method, string $routeName, string $modelClass, array $payload) {
    $record = $modelClass === AppointmentSession::class ? $this->sessionA
        : $modelClass::factory()->create(['doctor_id' => $this->doctorA->id, 'branch_id' => $this->branchA->id]);

    expect($this->actingAs($this->adminA)->json($method, route($routeName, $record), $payload)->status())->not->toBeIn([403, 404]);
})->with('route sesi dan jadwal Admin');

dataset('route halaman pasien petugas Admin', [
    'detail pasien' => ['GET', 'staff.patients.show', []],
    'ubah identitas pasien' => ['PATCH', 'staff.patients.update', ['address' => 'Dicoba ubah']],
    'pindah akun pasien' => ['POST', 'staff.patients.move-account', ['account_user_id' => 1, 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'other']],
    'tautkan akun pasien' => ['POST', 'staff.patients.link-account', ['account_user_id' => 1, 'relationship_to_account' => 'other', 'identity_verified' => true]],
    'pindah akun baru pasien' => ['POST', 'staff.patients.move-new-account', ['name' => 'Akun Dicoba', 'phone' => '081299990000', 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'self']],
    'buat kode reset password pasien' => ['POST', 'staff.patients.password-reset.store', ['verification_method' => 'KTP asli', 'reason' => 'Dicoba reset']],
]);

it('TC-36, D-132, D-244 (4): Admin cabang sendiri dapat membuka detail pasien cabangnya tanpa data klinis', function () {
    $patient = ($this->makeAppointment)($this->sessionA)->patient;

    $this->actingAs($this->adminA)->get(route('staff.patients.show', $patient))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('visits', null)->where('follow_ups', null)->where('files', null)->where('can_manage_files', false));
});

it('TC-36, D-85, D-244 (4): Admin cabang sendiri boleh mengubah toleransi dokter cabangnya', function () {
    $this->actingAs($this->adminA)->patch(route('staff.doctors.late-tolerance.update', $this->doctorA), ['late_after_minutes' => 30])->assertRedirect();

    expect($this->doctorA->refresh()->late_after_minutes)->toBe(30);
});

it('D-244 (4): Admin multi-cabang mengoperasikan kedua cabang; Admin tanpa cabang ditolak', function () {
    $inB = ($this->makeAppointment)($this->sessionB, state: 'pendingApproval');

    $this->actingAs($this->adminAB)->get(route('staff.appointments.show', $inB))->assertOk();
    $this->actingAs($this->adminNone)->get(route('staff.appointments.show', $inB))->assertForbidden();
});

// ---------------------------------------------------------------- klinis tetap tertutup

dataset('route klinis kunjungan Admin', [
    'lihat halaman kunjungan' => ['GET', 'staff.visits.show', []],
    'cetak PDF ringkasan kunjungan' => ['GET', 'staff.visits.summary-pdf', []],
    'simpan catatan medis' => ['PATCH', 'staff.visits.medical-record.update', ['diagnosis' => 'Dicoba ubah']],
    'simpan odontogram' => ['PUT', 'staff.visits.odontogram.update', ['entries' => []]],
    'ubah visibilitas' => ['PUT', 'staff.visits.medical-record.visibility.update', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
    'tambah tindak lanjut' => ['POST', 'staff.visits.follow-ups.store', ['control_date' => '2036-12-01']],
    'unggah lampiran' => ['POST', 'staff.visits.files.store', ['files' => []]],
    'ajukan perubahan' => ['POST', 'staff.visits.medical-record.change-requests.store', ['reason' => 'Dicoba', 'fields' => []]],
]);

it('TC-36, ACCESS-07, D-244 (4): Admin ber-cabang ditolak di kunjungan cabangnya walau diberi semua izin klinis manual', function (string $method, string $routeName, array $payload) {
    $visit = Visit::factory()->for(($this->makeAppointment)($this->sessionA))->create();
    $before = $visit->refresh()->getRawOriginal();
    $this->adminA->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-records.request-change', 'medical-files.manage', 'assistants.manage']);

    $this->actingAs($this->adminA->fresh())->json($method, route($routeName, $visit), $payload)->assertForbidden();

    expect($visit->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route klinis kunjungan Admin');

it('ACCESS-07, D-244 (4): VisitPolicy menolak Admin ber-cabang di semua kemampuan klinis walau diberi izin manual', function (string $ability) {
    $visit = Visit::factory()->for(($this->makeAppointment)($this->sessionA))->create();
    $this->adminA->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-files.manage']);

    expect(Gate::forUser($this->adminA->fresh())->allows($ability, $visit))->toBeFalse();
})->with(['view', 'updateMedicalRecord', 'updateOdontogram', 'updateVisibility', 'updateFollowUp', 'manageMedicalFiles', 'uploadMedicalFile']);

it('TC-36, ACCESS-10, D-244 (4): halaman dan aksi delegasi serta permintaan perubahan tertutup bagi Admin ber-cabang', function () {
    $this->adminA->givePermissionTo(['assistants.manage', 'medical-records.view', 'medical-records.edit', 'medical-records.request-change']);
    $admin = $this->adminA->fresh();

    $this->actingAs($admin)->get(route('staff.delegations.index'))->assertForbidden();
    $this->post(route('staff.delegations.store'), [])->assertForbidden();
    $this->get(route('staff.change-requests.index'))->assertForbidden();
});

it('D-244 (4), D-241 butir 2: pintasan T11.1 — Admin ber-cabang tidak mendapat visit_url (antrean dan detail) tetapi mendapat patient_url cabangnya', function () {
    $appointment = ($this->makeAppointment)($this->sessionA, ['status' => AppointmentStatus::InService, 'queue_number' => 1, 'sort_order' => 1]);
    Visit::factory()->for($appointment)->create();
    $this->sessionA->update(['starts_at' => now('UTC')->subMinutes(15), 'ends_at' => now('UTC')->addMinutes(15)]);

    $this->actingAs($this->adminA)->getJson(route('polling.staff.sessions.queue', $this->sessionA))->assertOk()
        ->assertJsonPath('appointments.0.visit_url', null);
    $this->get(route('staff.appointments.show', $appointment))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.visit_url', null)
            ->where('appointment.patient_url', route('staff.patients.show', $appointment->patient, absolute: false)));
});

it('ACCESS-09, D-242 (1), D-244 (4): Admin yang semua cabangnya nonaktif tidak mendapat praktik apa pun (gerbang tidak menolak, lingkup kosong)', function () {
    SystemSetting::factory()->create(['key' => 'default_session_capacity', 'value' => 9]);
    $this->branchA->update(['is_active' => false]);
    $admin = $this->adminA->fresh();

    expect($admin->isAdminWithoutBranch())->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAnyForStaff', Patient::class))->toBeTrue()
        ->and(DoctorBranch::query()->operableBy($admin)->count())->toBe(0)
        ->and(DoctorBranch::query()->operableBy($admin, 'appointments.manage')->count())->toBe(0)
        ->and($admin->canOperatePractice($this->doctorA, $this->branchA))->toBeFalse();
    $this->actingAs($admin)->get(route('staff.sessions.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0)->has('doctors', 0));
});
