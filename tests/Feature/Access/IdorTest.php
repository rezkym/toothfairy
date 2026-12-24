<?php

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\Clinic;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\AppointmentApproved;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

dataset('route catatan medis berparameter', [
    'simpan catatan medis' => ['PATCH', 'staff.visits.medical-record.update', ['diagnosis' => 'Dicoba ubah']],
    'lihat halaman kunjungan' => ['GET', 'staff.visits.show', []],
    'simpan odontogram' => ['PUT', 'staff.visits.odontogram.update', ['entries' => []]],
    'ubah visibilitas' => ['PUT', 'staff.visits.medical-record.visibility.update', ['field' => 'diagnosis', 'is_visible_to_patient' => true]],
    'unggah lampiran' => ['POST', 'staff.visits.files.store', ['files' => []]],
    'cetak PDF ringkasan kunjungan' => ['GET', 'staff.visits.summary-pdf', []],
    'riwayat satu gigi' => ['GET', 'staff.visits.odontogram.history', [], ['tooth' => 16]],
]);

dataset('route pengajuan perubahan medis', [
    'ajukan perubahan' => ['staff.visits.medical-record.change-requests.store'],
]);

dataset('route periodontal dan jenis gigi berparameter', [
    'simpan periodontal' => [
        'staff.visits.periodontal.update', ['tooth' => 23], ['sites' => [['site' => 'mid_buccal', 'probing_depth_mm' => 4]]],
    ],
    'simpan jenis gigi' => ['staff.visits.dentition.update', [], ['dentition' => 'mixed']],
]);

it('TC-36, D-253: dokter asing, kunjungan hilang, pasien dan Superadmin tidak dapat mengubah data gigi', function (string $routeName, array $parameters, array $payload) {
    $record = MedicalRecord::factory()->create(['diagnosis' => 'Diagnosis privat']);
    $visit = $record->visit;
    $url = route($routeName, ['visit' => $visit, ...$parameters]);
    $missing = route($routeName, ['visit' => $visit->id + 1000, ...$parameters]);
    $anotherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($anotherDoctor)->putJson($url, $payload)->assertNotFound()->assertDontSee('Diagnosis privat');
    $this->putJson($missing, $payload)->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->putJson($url, $payload)->assertForbidden()->assertDontSee('Diagnosis privat');
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $superadmin->givePermissionTo('medical-records.edit');
    $this->actingAs($superadmin)->putJson($url, $payload)->assertForbidden()->assertDontSee('Diagnosis privat');

    $this->assertDatabaseCount('periodontal_measurements', 0);
    $this->assertDatabaseCount('patient_dentition_preferences', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route periodontal dan jenis gigi berparameter');

it('TC-36, D-175: pengajuan kunjungan asing atau hilang 404, pasien 403 tanpa perubahan atau isi klinis', function (string $routeName) {
    $record = MedicalRecord::factory()->create(['diagnosis' => 'Diagnosis privat']);
    $visit = $record->visit;
    $ownPractice = DoctorBranch::factory()->create();
    $assistant = User::factory()->assistantOf($ownPractice->doctor, $ownPractice->branch)->withCurrentConsent()->create();
    $before = $record->refresh()->getRawOriginal();
    $body = ['proposed_values' => ['diagnosis' => 'Usulan'], 'reason' => 'Alasan'];
    $this->actingAs($assistant)->postJson(route($routeName, $visit), $body)->assertNotFound()->assertDontSee('Diagnosis privat');
    $this->postJson(route($routeName, $visit->id + 1000), $body)->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->postJson(route($routeName, $visit), $body)->assertForbidden();
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_change_requests', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route pengajuan perubahan medis');

dataset('route keputusan perubahan medis', [
    'setujui perubahan' => ['staff.change-requests.approve', []],
    'tolak perubahan' => ['staff.change-requests.reject', ['review_note' => 'Catatan penolakan']],
]);

it('TC-36, D-175: request dokter lain atau hilang 404 dan tanpa hak termasuk permission manual 403 tanpa bocor atau tulis', function (string $routeName, array $body) {
    $request = MedicalChangeRequest::factory()->create(['reason' => 'Alasan privat']);
    $record = $request->medicalRecord;
    $before = $request->refresh()->getRawOriginal();
    $recordBefore = $record->getRawOriginal();
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($other)->postJson(route($routeName, $request), $body)->assertNotFound()->assertDontSee('Alasan privat');
    $this->postJson(route($routeName, $request->id + 1000), $body)->assertNotFound();
    foreach (['patient', 'assistant', 'admin', 'superadmin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo('medical-records.edit');
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $actor->id, 'status' => 'active', 'configured_at' => now()]);
        }
        $this->actingAs($actor)->postJson(route($routeName, $request), $body)->assertForbidden()->assertDontSee('Alasan privat');
    }
    $owner = $record->visit->doctor->user;
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $consent = ConsentText::query()->where('is_active', true)->sole();
    Consent::factory()->create(['user_id' => $owner->id, 'consent_text_id' => $consent->id]);
    $this->actingAs($owner)->postJson(route($routeName, $request), $body)->assertForbidden();
    expect($request->refresh()->getRawOriginal())->toBe($before)->and($record->refresh()->getRawOriginal())->toBe($recordBefore);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route keputusan perubahan medis');

it('TC-36, D-165: kunjungan dokter lain atau hilang 404 dan pasien 403 tanpa data klinis atau perubahan', function (string $method, string $routeName, array $payload, array $parameters = []) {
    $actor = User::factory()->doctor()->withCurrentConsent()->create();
    $record = MedicalRecord::factory()->create(['diagnosis' => 'Diagnosis privat']);
    $visit = $record->visit;
    $before = $record->refresh()->getRawOriginal();
    $this->actingAs($actor)->json($method, route($routeName, ['visit' => $visit, ...$parameters]), $payload)->assertNotFound()->assertDontSee('Diagnosis privat');
    $this->json($method, route($routeName, ['visit' => $visit->id + 1000, ...$parameters]), $payload)->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->json($method, route($routeName, ['visit' => $visit, ...$parameters]), $payload)->assertForbidden()->assertDontSee('Diagnosis privat');
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_records', 1);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route catatan medis berparameter');

dataset('route tindak lanjut berparameter', [
    'buat tindak lanjut' => ['POST', 'staff.visits.follow-ups.store', false],
    'ubah tindak lanjut' => ['PATCH', 'staff.follow-ups.update', true],
]);

it('TC-36, D-188: tindak lanjut kunjungan dokter lain atau hilang 404, pasien 403 tanpa data klinis atau perubahan', function (string $method, string $routeName, bool $onFollowUp) {
    $followUp = FollowUp::factory()->create(['note' => 'Saran privat']);
    $target = $onFollowUp ? $followUp : $followUp->visit;
    $actor = User::factory()->doctor()->withCurrentConsent()->create();
    $before = $followUp->refresh()->getRawOriginal();
    $payload = ['note' => 'Dicoba ubah'];
    $this->actingAs($actor)->json($method, route($routeName, $target), $payload)->assertNotFound()->assertDontSee('Saran privat');
    $this->json($method, route($routeName, $target->id + 1000), $payload)->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->json($method, route($routeName, $target), $payload)->assertForbidden()->assertDontSee('Saran privat');
    expect($followUp->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route tindak lanjut berparameter');

dataset('route notifikasi berparameter', [
    'tandai dibaca' => ['notifications.read'],
]);

it('TC-36, D-159: UUID notifikasi asing hilang dan morph lain 404 tanpa perubahan', function (string $routeName) {
    $actor = User::factory()->withCurrentConsent()->create();
    $other = User::factory()->create();
    $notification = $other->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => AppointmentApproved::class,
        'data' => ['message' => 'Identitas privat'],
    ]);
    $before = $notification->refresh()->getRawOriginal();
    $morphId = (string) Str::uuid();
    DB::table('notifications')->insert([
        'id' => $morphId, 'type' => AppointmentApproved::class,
        'notifiable_type' => Patient::class, 'notifiable_id' => $actor->id, 'data' => '{}',
    ]);
    foreach ([$notification->id, (string) Str::uuid(), $morphId] as $id) {
        $this->actingAs($actor)->postJson(route($routeName, $id))->assertNotFound()->assertDontSee('Identitas privat');
    }
    expect($notification->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseHas('notifications', ['id' => $morphId, 'read_at' => null]);
})->with('route notifikasi berparameter');

dataset('route polling antrean petugas berparameter', [
    'antrean petugas' => ['polling.staff.sessions.queue'],
]);

it('TC-36, D-90/156: ID polling sesi asing atau hilang 404, pasien 403, tanpa identitas atau evaluasi late', function (string $routeName) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $staff->doctor()->sole();
    $doctor->update(['late_after_minutes' => 5]);
    $ownPractice = DoctorBranch::factory()->create(['doctor_id' => $doctor->id]);
    $assistant = User::factory()->assistantOf($doctor, $ownPractice->branch)->withCurrentConsent()->create();
    $otherPractice = DoctorBranch::factory()->create(['doctor_id' => $doctor->id]);
    $foreign = AppointmentSession::factory()->running()->create(['doctor_id' => $doctor->id, 'branch_id' => $otherPractice->branch_id]);
    $appointment = Appointment::factory()->registered()->for($foreign, 'session')->for(Patient::factory()->state(['name' => 'Identitas privat']))
        ->create(['approved_at' => now()->subHour()]);
    $before = $appointment->refresh()->getRawOriginal();
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    foreach ([$assistant, $otherDoctor] as $actor) {
        $this->actingAs($actor)->getJson(route($routeName, $foreign))->assertNotFound()->assertDontSee('Identitas privat');
        $this->getJson(route($routeName, $foreign->id + 1000))->assertNotFound();
    }
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->getJson(route($routeName, $foreign))->assertForbidden();
    expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($foreign->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with('route polling antrean petugas berparameter');

dataset('route polling pasien berparameter', [
    'summary publik' => ['polling.sessions.summary', true],
    'status milik saya' => ['polling.my-appointments.show', false],
]);

it('TC-36, D-155: summary publik hanya ringkasan dan status pendaftaran asing tetap 404', function (string $routeName, bool $isPublic) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $appointment = Appointment::factory()->for(Patient::factory()->state(['name' => 'Identitas privat']))->create();
    $record = $isPublic ? $appointment->session : $appointment;
    $this->actingAs($owner)->getJson(route($routeName, $record))->assertStatus($isPublic ? 200 : 404)
        ->assertDontSee('Identitas privat')->assertDontSee($appointment->reference_number);
    $this->getJson(route($routeName, $record->id + 1000))->assertNotFound();
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route polling pasien berparameter');

dataset('route halaman pasien petugas', [
    'detail pasien' => ['GET', 'staff.patients.show', []],
    'ubah identitas pasien' => ['PATCH', 'staff.patients.update', ['address' => 'Dicoba ubah']],
    'pindah akun pasien' => ['POST', 'staff.patients.move-account', ['account_user_id' => 1, 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'other']],
    'tautkan akun pasien' => ['POST', 'staff.patients.link-account', ['account_user_id' => 1, 'relationship_to_account' => 'other', 'identity_verified' => true]],
    'pindah akun baru pasien' => ['POST', 'staff.patients.move-new-account', ['name' => 'Akun Dicoba', 'phone' => '081299990000', 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'self']],
    'buat kode reset password pasien' => ['POST', 'staff.patients.password-reset.store', ['verification_method' => 'KTP asli', 'reason' => 'Dicoba reset']],
]);

it('TC-36, D-132: pasien di luar aturan detail atau hilang memberi 404 dan tanpa patients.manage 403 tanpa perubahan', function (string $method, string $routeName, array $payload) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $patient = Patient::factory()->create(['name' => 'Identitas privat', 'nik' => '1234567890123456', 'address' => 'Alamat asli']);
    Appointment::factory()->create(['patient_id' => $patient->id]);
    $before = $patient->refresh()->getRawOriginal();
    $this->actingAs($staff)->json($method, route($routeName, $patient), $payload)->assertNotFound()
        ->assertDontSee('Identitas privat')->assertDontSee('1234567890123456');
    $this->json($method, route($routeName, $patient->id + 1000), $payload)->assertNotFound();

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->json($method, route($routeName, $patient), $payload)->assertForbidden();
    expect($patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route halaman pasien petugas');

it('TC-36, D-138: detail pendaftaran asing offline atau hilang memberi 404 tanpa membocorkan data', function () {
    $actor = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $appointment = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => $accountUserId, 'name' => 'Identitas privat']))->create();
        $this->actingAs($actor)->getJson(route('patient.appointments.show', $appointment))->assertNotFound()
            ->assertDontSee('Identitas privat')->assertDontSee($appointment->reference_number);
        $this->getJson(route('patient.appointments.show', $appointment->id + 1000))->assertNotFound();
    }
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-36, D-141: detail pendaftaran petugas asing, offline, atau hilang memberi 404 tanpa data dan pasien 403', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $appointment = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => $accountUserId, 'name' => 'Identitas privat']))->create();
        $this->actingAs($staff)->getJson(route('staff.appointments.show', $appointment))->assertNotFound()
            ->assertDontSee('Identitas privat')->assertDontSee($appointment->reference_number);
        $this->getJson(route('staff.appointments.show', $appointment->id + 1000))->assertNotFound();

        $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
        $this->actingAs($outsider)->getJson(route('staff.appointments.show', $appointment))->assertForbidden()
            ->assertDontSee('Identitas privat')->assertDontSee($appointment->reference_number);
    }
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

dataset('route JSON kalender asisten', [
    'detail pendaftaran kalender' => ['staff.calendar.appointments.show'],
    'riwayat kunjungan kalender' => ['staff.calendar.appointments.visit-history'],
]);

it('TC-36, D-386: JSON kalender asisten memberi 404 untuk dokter praktik lain, Admin cabang lain, dan ID hilang, tanpa data pasien', function (string $routeName) {
    $scope = idorAdminBranches();
    $appointment = idorAdminAppointment($scope['sessionB']);
    $doctorOfAnotherPractice = User::factory()->doctor()->withCurrentConsent()->create();
    foreach ([$scope['adminA'], $doctorOfAnotherPractice] as $actor) {
        $this->actingAs($actor)->getJson(route($routeName, $appointment))->assertNotFound()
            ->assertDontSee('Identitas privat')->assertDontSee($appointment->reference_number);
        $this->getJson(route($routeName, $appointment->id + 1000))->assertNotFound();
    }
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route JSON kalender asisten');

dataset('route pembatalan pendaftaran', [
    'batal pasien' => ['patient.appointments.cancel', false, []],
    'batal petugas' => ['staff.appointments.cancel', true, ['cancellation_reason' => 'Dokter berhalangan']],
]);

it('TC-36, D-130: ID pembatalan asing offline atau hilang memberi 404 tanpa perubahan', function (string $routeName, bool $byStaff, array $payload) {
    $actor = $byStaff ? User::factory()->doctor()->withCurrentConsent()->create() : User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $appointment = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => $accountUserId]))->create();
        $before = $appointment->refresh()->getRawOriginal();
        $this->actingAs($actor)->postJson(route($routeName, $appointment), $payload)->assertNotFound();
        $this->postJson(route($routeName, $appointment->id + 1000), $payload)->assertNotFound();
        expect($appointment->refresh()->getRawOriginal())->toBe($before)
            ->and($appointment->session->queue_version)->toBe(0)
            ->and($appointment->session->appointments()->consumingCapacity()->count())->toBe(1);
    }
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route pembatalan pendaftaran');

dataset('route ubah jadwal pendaftaran', [
    'ubah jadwal pasien' => ['patient.appointments.reschedule', false],
    'ubah jadwal petugas' => ['staff.appointments.reschedule', true],
]);

it('TC-36, D-131: ID ubah jadwal asing offline atau hilang memberi 404 tanpa perubahan', function (string $routeName, bool $byStaff) {
    // D-266: ubah jadwal staf bukan tugas dokter; aktor staf = Admin cabang lain (di luar scope → 404).
    $actor = $byStaff ? User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create() : User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $target = AppointmentSession::factory()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $appointment = Appointment::factory()->registered()->for(Patient::factory()->state(['account_user_id' => $accountUserId, 'name' => 'Identitas privat']))->create();
        $before = $appointment->refresh()->getRawOriginal();
        $this->actingAs($actor)->postJson(route($routeName, $appointment), ['appointment_session_id' => $target->id])->assertNotFound()->assertDontSee('Identitas privat');
        $this->postJson(route($routeName, $appointment->id + 1000), ['appointment_session_id' => $target->id])->assertNotFound();
        expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($appointment->session->queue_version)->toBe(0);
    }
    expect($target->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointments', 2);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route ubah jadwal pendaftaran');

it('TC-36, D-131: ID query mode ubah jadwal asing offline atau hilang memberi 404', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $staff = User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create())->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $appointment = Appointment::factory()->registered()->for(Patient::factory()->state(['account_user_id' => $accountUserId, 'name' => 'Identitas privat']))->create();
        foreach ([[$owner, '/booking'], [$staff, '/staff/walk-in/create']] as [$actor, $url]) {
            foreach ([$appointment->id, $appointment->id + 1000] as $id) {
                $this->actingAs($actor)->get($url.'?reschedule_appointment_id='.$id)->assertNotFound()->assertDontSee('Identitas privat');
            }
        }
    }
});

dataset('identitas walk-in', [
    'sesi asing' => ['appointment_session_id', false],
    'sesi hilang' => ['appointment_session_id', true],
    'pasien hilang' => ['patient_id', true],
]);

it('TC-36, D-128: ID body walk-in hilang atau sesi asing tetap 404 tanpa perubahan', function (string $field, bool $missing) {
    $branch = Branch::factory()->create();
    $doctor = User::factory()->doctor()->create()->doctor()->sole();
    $staff = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $foreign = AppointmentSession::factory()->create();
    $patient = Patient::factory()->create();
    $payload = ['patient_mode' => 'existing', 'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'identity_verified' => true];
    $payload[$field] = $missing ? 99999999 : $foreign->id;
    $this->actingAs($staff)->postJson('/staff/walk-in', $payload)->assertNotFound();
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($session->fresh()->queue_version)->toBe(0)->and($foreign->fresh()->queue_version)->toBe(0);
})->with('identitas walk-in');

it('TC-36, D-128: ID filter walk-in asing atau hilang ditolak tanpa membuka identitas', function () {
    $own = DoctorBranch::factory()->create();
    $staff = User::factory()->assistantOf($own->doctor, $own->branch)->withCurrentConsent()->create();
    $foreign = DoctorBranch::factory()->create();
    $this->actingAs($staff);
    foreach ([['branch_id' => $foreign->branch_id], ['doctor_id' => $foreign->doctor_id], ['patient_id' => 99999999],
        ['branch_id' => 99999999], ['doctor_id' => 99999999]] as $query) {
        $this->get('/staff/walk-in/create?'.http_build_query($query))->assertNotFound();
    }
});

dataset('route keputusan pendaftaran', [
    'setujui' => ['staff.appointments.approve', []],
    'tolak' => ['staff.appointments.reject', ['rejection_reason' => 'Dokter berhalangan']],
]);

it('TC-36, D-120: keputusan atas ID asing dan hilang memberi 404 tanpa mengubah kuota atau data', function (string $routeName, array $payload) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $appointment = Appointment::factory()->create();
    $before = $appointment->refresh()->getRawOriginal();
    $this->actingAs($staff)->postJson(route($routeName, $appointment), $payload)->assertNotFound();
    $this->postJson(route($routeName, $appointment->id + 1), $payload)->assertNotFound();

    expect($appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($appointment->session->queue_version)->toBe(0)
        ->and($appointment->session->appointments()->consumingCapacity()->count())->toBe(1);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route keputusan pendaftaran');

dataset('identitas booking online', [
    'booking pasien' => ['patient.appointments.store'],
]);

it('TC-36, BOOK-19, D-117: body pasien asing dan offline memberi 404 tanpa booking event atau kuota berubah', function (string $routeName) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $patient = Patient::factory()->create(['account_user_id' => $accountUserId, 'name' => 'Identitas privat']);
        $this->actingAs($owner)->postJson(route($routeName), [
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id,
        ])->assertNotFound()->assertDontSee('Identitas privat');
    }
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($session->refresh()->queue_version)->toBe(0);
})->with('identitas booking online');

it('TC-36, D-105/117: ID query booking hilang nonaktif atau dokter di luar cabang memberi 404', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($owner)->get('/booking')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/booking/create'));
    $branch = Branch::factory()->create();
    $doctor = Doctor::factory()->create();
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    foreach ([['branch_id' => $inactiveBranch->id], ['branch_id' => $inactiveBranch->id + 1],
        ['branch_id' => $branch->id, 'doctor_id' => $doctor->id], ['branch_id' => $branch->id, 'doctor_id' => $doctor->id + 1]] as $query) {
        $this->actingAs($owner)->get('/booking?'.http_build_query($query))->assertNotFound();
    }
    $this->assertDatabaseCount('appointments', 0);
});

dataset('route sesi berparameter', [
    'ubah sesi' => ['staff.sessions.update', ['capacity' => 8]],
]);

it('TC-36, D-100: ID sesi di luar scope dan ID hilang memberi 404 tanpa perubahan', function (string $routeName, array $payload) {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create();
    $before = $session->refresh()->getRawOriginal();
    $this->actingAs($owner)->patch(route($routeName, $session), $payload)->assertNotFound();
    $this->patch(route($routeName, $session->id + 1), $payload)->assertNotFound();
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');
    $this->actingAs($patient)->patch(route($routeName, $session), $payload)->assertForbidden();
    expect($session->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route sesi berparameter');

dataset('route pratinjau penerima WhatsApp sesi', [
    'ubah jam' => ['time'],
    'batal sesi' => ['cancel'],
]);

it('TC-36, D-853: ID sesi pratinjau penerima WhatsApp di luar scope dan ID hilang memberi 404, peran tanpa izin 403, tanpa data pasien bocor', function (string $change) {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create();
    Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat', 'phone' => '6281200001111']), 'patient')->create(['appointment_session_id' => $session->id]);
    $this->actingAs($owner)->getJson(route('staff.sessions.whatsapp-recipients', ['session' => $session, 'change' => $change]))
        ->assertNotFound()->assertDontSee('Identitas privat')->assertDontSee('6281200001111');
    $this->getJson(route('staff.sessions.whatsapp-recipients', ['session' => $session->id + 1000, 'change' => $change]))->assertNotFound();
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');
    $this->actingAs($patient)->getJson(route('staff.sessions.whatsapp-recipients', ['session' => $session, 'change' => $change]))->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route pratinjau penerima WhatsApp sesi');

it('TC-36, D-853: pratinjau penerima WhatsApp pendaftaran membuang ID di luar scope dan ID hilang tanpa membedakannya', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $foreign = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat', 'phone' => '6281200001111']), 'patient')->create();

    $this->actingAs($owner)->postJson(route('staff.appointments.whatsapp-recipients'), ['ids' => [$foreign->id, $foreign->id + 1000], 'action' => 'approve'])
        ->assertOk()->assertExactJson(['recipients' => [], 'not_found_count' => 2])->assertDontSee('Identitas privat')->assertDontSee('6281200001111');
});

dataset('route onboarding berparameter', [
    'halaman onboarding' => ['staff.onboarding.show', 'get'],
    'selesaikan onboarding' => ['staff.onboarding.complete', 'post'],
]);

it('TC-36, ACCESS-05/07, D-92: ID assignment asisten lain dan ID hilang memberi 404 tanpa perubahan', function (string $routeName, string $method) {
    $assistant = User::factory()->withCurrentConsent()->create();
    $assistant->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create();
    $before = $assignment->refresh()->getRawOriginal();
    $this->actingAs($assistant)->{$method}(route($routeName, $assignment))->assertNotFound();
    $this->{$method}(route($routeName, $assignment->id + 1))->assertNotFound();
    expect($assignment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route onboarding berparameter');

it('TC-36, D-92: akun tanpa role atau permission tidak dapat membuka maupun menyelesaikan onboarding', function (string $routeName, string $method) {
    $assignment = DoctorAssistantAssignment::factory()->create();
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');
    $this->actingAs($patient)->{$method}(route($routeName, $assignment))->assertForbidden();
    Role::findByName('assistant')->revokePermissionTo('schedules.manage');
    $assistant = User::factory()->withCurrentConsent()->create();
    $assistant->assignRole('assistant');
    $assignment->update(['assistant_user_id' => $assistant->id]);
    $this->actingAs($assistant)->{$method}(route($routeName, $assignment))->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route onboarding berparameter');

dataset('route jadwal berparameter', [
    'jadwal rutin' => ['staff.schedules.update', PracticeSchedule::class, ['is_active' => false]],
    'pengecualian' => ['staff.schedule-exceptions.update', ScheduleException::class, ['reason' => 'Sisipan']],
]);

it('TC-36, D-90: ID jadwal di luar scope dan ID hilang memberi 404 tanpa perubahan', function (string $routeName, string $modelClass, array $payload) {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $record = $modelClass::factory()->create();
    $before = $record->refresh()->getRawOriginal();
    $this->actingAs($owner)->patch(route($routeName, $record), $payload)->assertNotFound();
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->patch(route($routeName, $record->id + 1), $payload)->assertNotFound();
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');
    $this->actingAs($patient)->patch(route($routeName, $record), $payload)->assertForbidden();
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route jadwal berparameter');

dataset('route assignment asisten berparameter', [
    'cabut assignment' => ['staff.assistant-assignments.destroy', 'delete', []],
]);

it('TC-36, ACCESS-06/07, D-86: ID assignment dokter lain ditolak tanpa perubahan assignment delegasi atau audit', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $assignment = DoctorAssistantAssignment::factory()->create();
    $delegation = MedicalEditDelegation::factory()->create([
        'doctor_id' => $assignment->doctor_id, 'assistant_user_id' => $assignment->assistant_user_id, 'branch_id' => $assignment->branch_id,
    ]);
    $before = $assignment->refresh()->getRawOriginal();
    $delegationBefore = $delegation->refresh()->getRawOriginal();

    $this->actingAs($owner)->{$method}(route($routeName, $assignment), $payload)->assertNotFound();
    expect($assignment->refresh()->getRawOriginal())->toBe($before)
        ->and($delegation->refresh()->getRawOriginal())->toBe($delegationBefore);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route assignment asisten berparameter');

it('TC-36, D-86: assignment tanpa hak kelola ditolak dan ID hilang memberi 404', function (string $routeName, string $method, array $payload) {
    $assignment = DoctorAssistantAssignment::factory()->create();
    $assistant = User::factory()->withCurrentConsent()->create();
    $assistant->assignRole('assistant');
    $before = $assignment->refresh()->getRawOriginal();
    $this->actingAs($assistant)->{$method}(route($routeName, $assignment), $payload)->assertForbidden();
    expect($assignment->refresh()->getRawOriginal())->toBe($before);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($owner)->{$method}(route($routeName, $assignment->id + 1), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route assignment asisten berparameter');

dataset('route toleransi dokter berparameter', [
    'ubah toleransi' => ['staff.doctors.late-tolerance.update', 'patch', ['late_after_minutes' => 30]],
]);

it('TC-36, D-85: mengganti ID dokter di luar scope tidak mengubah toleransi atau audit', function (string $routeName, string $method, array $payload) {
    $branch = Branch::factory()->create();
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $ownDoctor = $owner->doctor()->sole();
    $otherDoctor = Doctor::factory()->create(['late_after_minutes' => 15]);
    foreach ([$ownDoctor, $otherDoctor] as $doctor) {
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    }
    $assistant = User::factory()->assistantOf($ownDoctor, $branch)->withCurrentConsent()->create();
    $before = $otherDoctor->refresh()->getRawOriginal();
    foreach ([$assistant, $owner] as $actor) {
        $this->actingAs($actor)->{$method}(route($routeName, $otherDoctor), $payload)->assertNotFound();
        expect($otherDoctor->refresh()->getRawOriginal())->toBe($before);
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with('route toleransi dokter berparameter');

it('TC-36, D-85: tanpa permission ditolak dan ID dokter hilang memberi 404', function (string $routeName, string $method, array $payload) {
    $doctor = Doctor::factory()->create(['late_after_minutes' => 15]);
    $patient = User::factory()->withCurrentConsent()->create();
    $patient->assignRole('patient');
    $before = $doctor->refresh()->getRawOriginal();
    $this->actingAs($patient)->{$method}(route($routeName, $doctor), $payload)->assertForbidden();
    expect($doctor->refresh()->getRawOriginal())->toBe($before);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->{$method}(route($routeName, $doctor->id + 1), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route toleransi dokter berparameter');

dataset('route dokter admin berparameter', [
    'ubah cabang praktik' => ['admin.doctors.branches.update', 'put', ['branch_ids' => []]],
    'ubah status dokter' => ['admin.doctors.status.update', 'patch', ['is_active' => false]],
]);

it('TC-36, D-222: tanpa branches.manage ditolak dan ID dokter hilang memberi 404 tanpa perubahan atau audit', function (string $routeName, string $method, array $payload) {
    $branch = Branch::factory()->create();
    $doctor = Doctor::factory()->create();
    $pair = DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $doctorBefore = $doctor->refresh()->getRawOriginal();
    $pairBefore = $pair->refresh()->getRawOriginal();
    $outsiders = [
        User::factory()->withCurrentConsent()->create(),
        User::factory()->doctor()->withCurrentConsent()->create(),
        User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create(),
    ];
    $outsiders[0]->assignRole('patient');
    foreach ($outsiders as $actor) {
        $this->actingAs($actor)->{$method}(route($routeName, $doctor), $payload)->assertForbidden();
    }
    expect($doctor->refresh()->getRawOriginal())->toBe($doctorBefore)->and($pair->refresh()->getRawOriginal())->toBe($pairBefore);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->{$method}(route($routeName, Doctor::query()->max('id') + 1), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route dokter admin berparameter');

dataset('route undangan asisten berparameter', [
    'cabut undangan' => ['staff.assistant-invites.destroy', 'delete', []],
]);

it('TC-36, ACCESS-07, D-83: dokter lain mendapat 404 tanpa mengubah undangan atau audit', function (string $routeName, string $method, array $payload) {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $invite = DoctorAssistantInvite::factory()->create();
    $before = $invite->refresh()->getRawOriginal();
    $this->actingAs($doctor)->{$method}(route($routeName, $invite), $payload)->assertNotFound();
    expect($invite->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route undangan asisten berparameter');

it('TC-36, D-83: akun tanpa hak kelola tidak dapat mencabut dan ID hilang memberi 404', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('assistant');
    $invite = DoctorAssistantInvite::factory()->create();
    $before = $invite->refresh()->getRawOriginal();
    $this->actingAs($user)->{$method}(route($routeName, $invite), $payload)->assertForbidden();
    expect($invite->refresh()->getRawOriginal())->toBe($before);
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($doctor)->{$method}(route($routeName, $invite->id + 1), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route undangan asisten berparameter');

dataset('route daftar undangan dokter berparameter', [
    'daftar undangan tertunda dokter' => ['admin.doctors.assistant-invites.index', 'get', []],
    'buat undangan asisten oleh Admin' => ['admin.doctors.assistant-invites.store', 'post', ['valid_days' => 7]],
]);

it('TC-36, D-241 butir 1, D-242 butir 5: daftar undangan dokter — ID dokter hilang 404 untuk Superadmin; dokter, asisten, pasien, dan tamu ditolak tanpa data', function (string $routeName, string $method, array $payload) {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor;
    DoctorAssistantInvite::factory()->create(['doctor_id' => $doctor->id]);
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->json($method, route($routeName, Doctor::query()->max('id') + 1000), $payload)->assertNotFound();
    foreach (['doctor', 'assistant', 'patient'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create();
        $actor->assignRole($role);
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create([
                'doctor_id' => $doctor->id, 'assistant_user_id' => $actor->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
            ]);
        }
        $this->actingAs($actor)->json($method, route($routeName, $doctor), $payload)->assertForbidden();
    }
    auth()->forgetGuards();
    $this->json($method, route($routeName, $doctor), $payload)->assertUnauthorized();
})->with('route daftar undangan dokter berparameter');

dataset('route cabang admin berparameter', [
    'ubah cabang' => ['admin.branches.update', 'patch', ['name' => 'Sisipan']],
    'ubah kuota sesi cabang' => ['admin.settings.session-quotas.update', 'patch', ['initial_capacity' => 3, 'max_capacity' => 8]],
]);

it('TC-36, ACCESS-08, D-76: mengganti ID cabang tidak membuka akses akun tanpa izin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');
    $branches = Branch::factory()->count(2)->create();
    foreach ($branches as $branch) {
        $before = $branch->refresh()->getRawOriginal();
        $this->actingAs($user)->{$method}(route($routeName, $branch), $payload)->assertForbidden();
        expect($branch->refresh()->getRawOriginal())->toBe($before);
    }
})->with('route cabang admin berparameter');

it('TC-36, ACCESS-08, D-76: cabang tidak ditemukan memberi 404 pada admin berizin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('superadmin');
    $missingId = (Branch::query()->max('id') ?? 0) + 1;
    $this->actingAs($user)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
})->with('route cabang admin berparameter');

it('TC-36, D-625: Admin cabang lain mendapat 404 pada kuota cabang yang bukan miliknya, tanpa baris kuota baru atau audit', function () {
    $own = Branch::factory()->create();
    $foreign = Branch::factory()->create();
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();

    $this->actingAs($admin)->patch(route('admin.settings.session-quotas.update', $foreign), ['initial_capacity' => 3, 'max_capacity' => 8])->assertNotFound();

    $this->assertDatabaseCount('branch_session_quotas', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

dataset('route jam buka cabang berparameter', [
    'baca jam buka' => ['admin.branches.opening-hours.show', 'get', [], false],
    'simpan jam buka mingguan' => ['admin.branches.opening-hours.update', 'put', ['days' => []], false],
    'tambah pengecualian' => ['admin.branches.opening-exceptions.store', 'post', ['date' => '2099-01-01', 'is_closed' => true], false],
    'ubah pengecualian' => ['admin.branches.opening-exceptions.update', 'patch', ['date' => '2099-01-02', 'is_closed' => true], true],
    'hapus pengecualian' => ['admin.branches.opening-exceptions.destroy', 'delete', [], true],
]);

/** @return array{0: array<string, mixed>, 1: Branch, 2: BranchOpeningException|null} */
function idorOpeningHoursTarget(bool $withException): array
{
    $branch = Branch::factory()->create();
    $exception = BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => '2099-06-01', 'reason' => 'Privat']);

    return [$withException ? ['branch' => $branch, 'opening_exception' => $exception] : ['branch' => $branch], $branch, $exception];
}

it('TC-36, D-619: mengganti ID cabang tidak membuka jam buka bagi akun tanpa izin, tanpa perubahan atau audit', function (string $routeName, string $method, array $payload, bool $withException) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    [$parameters, , $exception] = idorOpeningHoursTarget($withException);
    $before = $exception->refresh()->getRawOriginal();

    $this->actingAs($user)->json($method, route($routeName, $parameters), $payload)->assertForbidden();

    expect($exception->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('branch_opening_hours', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route jam buka cabang berparameter');

it('TC-36, D-619: cabang tidak ditemukan 404 pada Superadmin; tamu diarahkan masuk', function (string $routeName, string $method, array $payload, bool $withException) {
    [, $branch, $exception] = idorOpeningHoursTarget($withException);
    $missing = ['branch' => $branch->id + 1000, 'opening_exception' => $exception->id];
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $this->actingAs($superadmin)->json($method, route($routeName, $withException ? $missing : ['branch' => $missing['branch']]), $payload)->assertNotFound();
    auth()->forgetGuards();
    $this->json($method, route($routeName, $withException ? ['branch' => $branch, 'opening_exception' => $exception] : ['branch' => $branch]), $payload)->assertUnauthorized();
})->with('route jam buka cabang berparameter');

it('TC-36, D-244 (4), D-619: Admin cabang lain 404, juga untuk pengecualian cabang lain lewat URL cabangnya sendiri, tanpa bocor atau perubahan', function (string $routeName, string $method, array $payload, bool $withException) {
    $scope = idorAdminBranches();
    $foreign = BranchOpeningException::factory()->create(['branch_id' => $scope['branchB']->id, 'date' => '2099-06-01', 'reason' => 'Privat']);
    $before = $foreign->refresh()->getRawOriginal();
    $urls = [['branch' => $scope['branchB']]];
    if ($withException) {
        $urls = [['branch' => $scope['branchB'], 'opening_exception' => $foreign], ['branch' => $scope['branchA'], 'opening_exception' => $foreign]];
    }

    foreach ($urls as $parameters) {
        $this->actingAs($scope['adminA'])->json($method, route($routeName, $parameters), $payload)->assertNotFound()->assertDontSee('Privat');
    }

    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('branch_opening_hours', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route jam buka cabang berparameter');

dataset('route kondisi gigi admin berparameter', [
    'ubah kondisi gigi' => ['admin.tooth-conditions.update', 'patch', ['label' => 'Sisipan']],
]);

it('TC-36, ODONTO-02, D-215: mengganti ID kondisi gigi tidak membuka akses akun tanpa izin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');
    foreach (ToothCondition::factory()->count(2)->create() as $condition) {
        $before = $condition->refresh()->getRawOriginal();
        $this->actingAs($user)->{$method}(route($routeName, $condition), $payload)->assertForbidden();
        expect($condition->refresh()->getRawOriginal())->toBe($before);
    }
    $this->assertDatabaseCount('activity_log', 0);
})->with('route kondisi gigi admin berparameter');

it('TC-36, ODONTO-02, D-215: kondisi gigi tidak ditemukan memberi 404 pada admin berizin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('superadmin');
    $missingId = (ToothCondition::query()->max('id') ?? 0) + 1;
    $this->actingAs($user)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route kondisi gigi admin berparameter');

dataset('route tindakan admin berparameter', [
    'ubah tindakan' => ['admin.treatments.update', 'patch', ['name' => 'Sisipan', 'is_active' => false]],
]);

it('TC-36, D-996: mengganti ID tindakan tidak membuka akses pasien atau Admin cabang lain', function (string $routeName, string $method, array $payload) {
    [$own, $other] = Branch::factory()->count(2)->create()->all();
    $treatment = Treatment::factory()->forBranch($other)->create();
    $before = $treatment->refresh()->getRawOriginal();

    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->{$method}(route($routeName, $treatment), $payload)->assertForbidden();
    $admin = User::factory()->adminOf($own)->withCurrentConsent()->create();
    $this->actingAs($admin)->{$method}(route($routeName, $treatment), $payload)->assertNotFound();
    $this->{$method}(route($routeName, $treatment->id + 1000), $payload)->assertNotFound();

    expect($treatment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route tindakan admin berparameter');

dataset('route teks persetujuan admin berparameter', [
    'detail versi' => ['admin.consent-texts.show', 'get', []],
    'aktifkan versi' => ['admin.consent-texts.activate', 'post', []],
]);

it('TC-36, OPS-09, D-216: mengganti ID teks persetujuan tidak membuka akses akun tanpa izin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');
    $inactive = ConsentText::factory()->create(['is_active' => false]);
    $activeBefore = ConsentText::query()->where('is_active', true)->pluck('id')->all();
    $before = $inactive->refresh()->getRawOriginal();
    $this->actingAs($user)->{$method}(route($routeName, $inactive), $payload)->assertForbidden();
    expect($inactive->refresh()->getRawOriginal())->toBe($before)
        ->and(ConsentText::query()->where('is_active', true)->pluck('id')->all())->toBe($activeBefore);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route teks persetujuan admin berparameter');

it('TC-36, OPS-09, D-216: teks persetujuan tidak ditemukan memberi 404 pada admin berizin tanpa audit', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('superadmin');
    $missingId = (ConsentText::query()->max('id') ?? 0) + 1;
    $this->actingAs($user)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route teks persetujuan admin berparameter');

dataset('route keluarga berparameter', [
    'lengkapi identitas' => ['patient.family-members.update', 'patch', ['address' => 'Sisipan']],
]);

it('TC-36, AUTH-16, D-70: pasien akun lain dan offline memberi 404 tanpa perubahan', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $patient = Patient::factory()->create(['account_user_id' => $accountUserId]);
        $before = $patient->refresh()->getRawOriginal();
        $this->actingAs($owner)->{$method}(route($routeName, $patient), $payload)->assertNotFound();
        expect($patient->refresh()->getRawOriginal())->toBe($before);
    }
})->with('route keluarga berparameter');

it('TC-36, D-70: identitas pasien tidak ditemukan tetap 404', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $missingId = Patient::query()->max('id') + 1;
    $this->actingAs($owner)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
})->with('route keluarga berparameter');

it('TC-36, domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62): akun asal kehilangan daftar dan akses ubah segera setelah pasien pindah', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $newOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);
    $patient->update(['account_user_id' => $newOwner->id]);

    $this->actingAs($owner)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('patient/family-members/index')->has('familyMembers', 1));
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Ditolak'])->assertNotFound();
    $this->actingAs($newOwner)->patch(route('patient.family-members.update', $patient), ['address' => 'Pemilik baru'])
        ->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));
    expect($patient->refresh()->address)->toBe('Pemilik baru');
});

dataset('route aksi antrean', [
    'check-in' => ['staff.appointments.check-in'],
    'panggil' => ['staff.appointments.call'],
    'selesai' => ['staff.appointments.complete'],
    'tidak hadir' => ['staff.appointments.no-show'],
    'pulihkan' => ['staff.appointments.restore'],
]);

it('TC-36, D-148: ID aksi antrean asing atau hilang memberi 404 dan tanpa queue.manage 403 tanpa perubahan', function (string $routeName) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $appointment = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat']))->create();
    $before = $appointment->refresh()->getRawOriginal();
    $this->actingAs($staff)->postJson(route($routeName, $appointment))->assertNotFound()->assertDontSee('Identitas privat');
    $this->postJson(route($routeName, $appointment->id + 1000))->assertNotFound();

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route($routeName, $appointment))->assertForbidden();
    expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($appointment->session->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route aksi antrean');

it('TC-36, D-148: sesi Panggil berikutnya asing atau hilang memberi 404 dan tanpa queue.manage 403 tanpa perubahan', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $waiting = Appointment::factory()->registered()->create(['status' => 'waiting']);
    $session = $waiting->session;
    $this->actingAs($staff)->postJson(route('staff.queue.call-next', $session))->assertNotFound();
    $this->postJson(route('staff.queue.call-next', $session->id + 1000))->assertNotFound();

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route('staff.queue.call-next', $session))->assertForbidden();
    expect($waiting->refresh()->status->value)->toBe('waiting')->and($session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 0);
});

it('TC-36, D-148: halaman antrean dengan session_id asing, hilang, atau bukan sesi hari ini memberi 404 tanpa data', function () {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $foreign = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat']))->create()->session;
    foreach ([$foreign->id, $foreign->id + 1000] as $id) {
        $this->actingAs($staff)->get(route('staff.queue.show', ['session_id' => $id]))->assertNotFound()->assertDontSee('Identitas privat');
    }
});

dataset('route reorder antrean per sesi', [
    'atur urutan' => ['staff.queue.reorder'],
]);

it('TC-36, D-153: sesi reorder asing atau hilang memberi 404, tanpa queue.manage 403, tanpa perubahan atau data bocor', function (string $routeName) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $staff->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $otherBranch->id]);
    $foreign = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $otherBranch->id]);
    $first = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat']))->create([
        'appointment_session_id' => $foreign->id, 'queue_number' => 1, 'sort_order' => 1,
    ]);
    $second = Appointment::factory()->registered()->create([
        'appointment_session_id' => $foreign->id, 'queue_number' => 2, 'sort_order' => 2,
    ]);
    $before = [$first->refresh()->getRawOriginal(), $second->refresh()->getRawOriginal()];
    $payload = ['ordered_appointment_ids' => [$second->id, $first->id], 'reason' => 'Dicoba ubah'];
    $this->actingAs($assistant)->postJson(route($routeName, $foreign), $payload)->assertNotFound()->assertDontSee('Identitas privat');
    $this->postJson(route($routeName, $foreign->id + 1000), $payload)->assertNotFound();
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($otherDoctor)->postJson(route($routeName, $foreign), $payload)->assertNotFound();
    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route($routeName, $foreign), $payload)->assertForbidden();
    expect([$first->refresh()->getRawOriginal(), $second->refresh()->getRawOriginal()])->toBe($before)
        ->and($foreign->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route reorder antrean per sesi');

dataset('route jadwal mundur per sesi', [
    'pasang atau ubah' => ['staff.queue.delay.update', 'putJson'],
    'hapus' => ['staff.queue.delay.destroy', 'deleteJson'],
    'kirim jadwal mundur' => ['staff.queue.delay.whatsapp', 'postJson'],
]);

it('TC-36, D-444 (domains/03-schedule-sessions/backend.md §4): sesi jadwal mundur asing atau hilang memberi 404, tanpa queue.manage 403, tanpa perubahan', function (string $routeName, string $method) {
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $foreign = Appointment::factory()->registered()->for(Patient::factory()->state(['name' => 'Identitas privat']))->create()->session;
    $before = $foreign->refresh()->getRawOriginal();
    $payload = ['minutes' => 30, 'reason' => 'doctor_late'];
    $this->actingAs($staff)->{$method}(route($routeName, $foreign), $payload)->assertNotFound()->assertDontSee('Identitas privat');
    $this->{$method}(route($routeName, $foreign->id + 1000), $payload)->assertNotFound();

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->{$method}(route($routeName, $foreign), $payload)->assertForbidden();
    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('session_delay_histories', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route jadwal mundur per sesi');

dataset('route delegasi medis berparameter', [
    'cabut delegasi' => ['staff.delegations.destroy', 'delete', []],
]);

it('TC-36, ACCESS-10, D-169: delegasi dokter lain 404 tanpa perubahan delegasi atau audit', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $delegation = MedicalEditDelegation::factory()->create();
    $before = $delegation->refresh()->getRawOriginal();
    $this->actingAs($owner)->{$method}(route($routeName, $delegation), $payload)->assertNotFound();
    expect($delegation->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route delegasi medis berparameter');

dataset('route keputusan permintaan delegasi', [
    'setujui permintaan' => ['staff.delegation-requests.approve', []],
    'tolak permintaan' => ['staff.delegation-requests.reject', ['review_note' => 'Catatan fiktif']],
]);

it('TC-36, D-32/D-172: request dokter lain dan ID hilang 404; tanpa hak termasuk permission manual 403 tanpa bocor atau tulis', function (string $routeName, array $payload) {
    $request = MedicalEditDelegationRequest::factory()->create(['reason' => 'Alasan privat']);
    $before = $request->refresh()->getRawOriginal();
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($otherDoctor)->postJson(route($routeName, $request), $payload)->assertNotFound()->assertDontSee('Alasan privat');
    $this->postJson(route($routeName, $request->id + 1000), $payload)->assertNotFound();
    foreach (['patient', 'assistant', 'admin', 'superadmin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo('assistants.manage');
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $actor->id, 'status' => 'active', 'configured_at' => now()]);
        }
        $this->actingAs($actor)->postJson(route($routeName, $request), $payload)->assertForbidden()->assertDontSee('Alasan privat');
    }
    $owner = $request->doctor()->sole()->user()->sole();
    Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    $owner->givePermissionTo('patients.manage');
    $consent = ConsentText::query()->where('is_active', true)->sole();
    Consent::factory()->create(['user_id' => $owner->id, 'consent_text_id' => $consent->id]);
    $this->actingAs($owner)->postJson(route($routeName, $request), $payload)->assertForbidden();
    expect($request->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route keputusan permintaan delegasi');

it('TC-36, ACCESS-10, D-169: delegasi tanpa hak kelola ditolak 403 dan ID hilang 404', function (string $routeName, string $method, array $payload) {
    $delegation = MedicalEditDelegation::factory()->create();
    $assistant = User::factory()->withCurrentConsent()->create();
    $assistant->assignRole('assistant');
    $before = $delegation->refresh()->getRawOriginal();
    $this->actingAs($assistant)->{$method}(route($routeName, $delegation), $payload)->assertForbidden();
    expect($delegation->refresh()->getRawOriginal())->toBe($before);
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($owner)->{$method}(route($routeName, $delegation->id + 1000), $payload)->assertNotFound();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route delegasi medis berparameter');

dataset('route lampiran medis berparameter', [
    'unduh lampiran' => ['GET', 'files.download', [], 404],
    'ubah visibilitas lampiran' => ['PUT', 'staff.files.visibility.update', ['is_visible_to_patient' => true], 403],
]);

it('TC-36, TC-30, D-185: lampiran kunjungan dokter lain atau hilang 404; pasien bukan pemilik tanpa isi file; tanpa perubahan atau audit', function (string $method, string $routeName, array $payload, int $patientStatus) {
    Storage::fake('medical');
    $visit = Visit::factory()->create();
    $media = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Rahasia Privat')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => 1, 'visible_to_patient' => true])->toMediaCollection('medical_files');
    $before = $media->refresh()->getRawOriginal();
    $actor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($actor)->json($method, route($routeName, $media), $payload)->assertNotFound()->assertDontSee('Rahasia Privat')->assertDontSee('%PDF', false);
    $this->json($method, route($routeName, $media->id + 1000), $payload)->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->json($method, route($routeName, $media), $payload)->assertStatus($patientStatus)->assertDontSee('%PDF', false);
    expect($media->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route lampiran medis berparameter');

dataset('route riwayat kunjungan pasien', [
    'lihat detail riwayat kunjungan' => ['GET', 'patient.visits.show'],
]);

it('TC-36, MED-11, D-191: riwayat kunjungan akun lain atau hilang 404 tanpa isi klinis; staf 403; tanpa tulis atau log', function (string $method, string $routeName) {
    $record = MedicalRecord::factory()->create(['summary' => 'Ringkasan privat', 'internal_note' => 'Catatan privat']);
    $visit = $record->visit;
    $visit->patient->update(['account_user_id' => User::factory()->create()->id]);
    $stranger = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $before = $record->refresh()->getRawOriginal();
    $this->actingAs($stranger)->json($method, route($routeName, $visit))->assertNotFound()->assertDontSee('Ringkasan privat')->assertDontSee('Catatan privat');
    $this->json($method, route($routeName, $visit->id + 1000))->assertNotFound();
    $doctor = $visit->doctor->user;
    Consent::factory()->create(['user_id' => $doctor->id, 'consent_text_id' => ConsentText::query()->where('is_active', true)->sole()->id]);
    $this->actingAs($doctor)->json($method, route($routeName, $visit))->assertForbidden()->assertDontSee('Ringkasan privat');
    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route riwayat kunjungan pasien');

dataset('route reset password pengguna', [
    'buat kode reset password pengguna' => ['POST', 'admin.users.password-reset.store', ['verification_method' => 'KTP asli', 'reason' => 'Dicoba reset']],
]);

it('TC-36, D-24, D-204: reset password pengguna — ID hilang 404; dokter, asisten, pasien dan tamu ditolak tanpa kode, audit atau notifikasi', function (string $method, string $routeName, array $payload) {
    $target = User::factory()->create();
    foreach ([User::factory()->doctor()->withCurrentConsent()->create(), User::factory()->patientWithSelfProfile()->withCurrentConsent()->create()] as $actor) {
        $this->actingAs($actor)->json($method, route($routeName, $target), $payload)->assertForbidden();
    }
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->json($method, route($routeName, User::query()->max('id') + 1000), $payload)->assertNotFound();
    $this->assertDatabaseCount('manual_password_resets', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with('route reset password pengguna');

dataset('route kelola pengguna berparameter', [
    'ubah role dan izin pengguna' => ['PUT', 'admin.users.access.update', ['roles' => ['admin'], 'permissions' => ['reports.view']]],
    'ubah status akun pengguna' => ['PATCH', 'admin.users.status.update', ['account_status' => 'inactive']],
    'ganti nomor HP pengguna' => ['PATCH', 'admin.users.phone.update', ['phone' => '081299990000', 'reason' => 'Pasien meminta nomor baru']],
]);

it('TC-36, ACCESS-08, D-213, D-220 (1): kelola pengguna — ID hilang 404; dokter, pasien, dan tamu ditolak (admin ber-users.manage hanya untuk ubah role) tanpa perubahan atau audit', function (string $method, string $routeName, array $payload) {
    $target = User::factory()->create();
    $target->assignRole('patient');
    $before = $target->refresh()->getRawOriginal();
    $admin = User::factory()->withCurrentConsent()->create();
    $admin->assignRole('admin');
    $admin->givePermissionTo('users.manage');
    $actors = [
        User::factory()->doctor()->withCurrentConsent()->create(),
        User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
    ];
    if ($routeName === 'admin.users.access.update') {
        $actors[] = $admin; // D-220 (1): Admin ber-users.manage boleh nonaktifkan/aktifkan akun non-Superadmin, ubah role tetap hanya Superadmin.
    }
    foreach ($actors as $actor) {
        $this->actingAs($actor)->json($method, route($routeName, $target), $payload)->assertForbidden();
    }
    $superadmin = User::factory()->withCurrentConsent()->create();
    $superadmin->assignRole('superadmin');
    $this->actingAs($superadmin)->json($method, route($routeName, User::query()->max('id') + 1000), $payload)->assertNotFound();
    auth()->forgetGuards();
    $this->json($method, route($routeName, $target), $payload)->assertUnauthorized();
    expect($target->refresh()->getRawOriginal())->toBe($before)->and($target->getRoleNames()->all())->toBe(['patient'])
        ->and($target->getDirectPermissions())->toHaveCount(0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route kelola pengguna berparameter');

// ---------------------------------------------------------------- Admin cabang lain → 404 (MT-T10.1-03, D-244 butir 4)

dataset('route aksi pendaftaran Admin cabang lain', [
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

dataset('route sesi dan jadwal Admin cabang lain', [
    'ubah sesi' => ['PATCH', 'staff.sessions.update', AppointmentSession::class, ['capacity' => 8]],
    'ubah jadwal rutin' => ['PATCH', 'staff.schedules.update', PracticeSchedule::class, ['is_active' => false]],
    'ubah pengecualian' => ['PATCH', 'staff.schedule-exceptions.update', ScheduleException::class, ['reason' => 'Sisipan']],
]);

dataset('route halaman pasien petugas Admin cabang lain', [
    'detail pasien' => ['GET', 'staff.patients.show', []],
    'ubah identitas pasien' => ['PATCH', 'staff.patients.update', ['address' => 'Dicoba ubah']],
    'pindah akun pasien' => ['POST', 'staff.patients.move-account', ['account_user_id' => 1, 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'other']],
    'tautkan akun pasien' => ['POST', 'staff.patients.link-account', ['account_user_id' => 1, 'relationship_to_account' => 'other', 'identity_verified' => true]],
    'pindah akun baru pasien' => ['POST', 'staff.patients.move-new-account', ['name' => 'Akun Dicoba', 'phone' => '081299990000', 'reason' => 'Dicoba pindah', 'relationship_to_account' => 'self']],
    'buat kode reset password pasien' => ['POST', 'staff.patients.password-reset.store', ['verification_method' => 'KTP asli', 'reason' => 'Dicoba reset']],
]);

/** Dua cabang, satu dokter per cabang, satu Admin cabang A; semua data uji ada di cabang B (milik Admin lain). */
function idorAdminBranches(): array
{
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $doctorB = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorB->id, 'branch_id' => $branchB->id]);
    $doctorA = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctorA->id, 'branch_id' => $branchA->id]);

    return [
        'adminA' => User::factory()->withCurrentConsent()->adminOf($branchA)->create(),
        'branchA' => $branchA, 'branchB' => $branchB, 'doctorA' => $doctorA, 'doctorB' => $doctorB,
        'sessionB' => AppointmentSession::factory()->create(['doctor_id' => $doctorB->id, 'branch_id' => $branchB->id]),
    ];
}

function idorAdminAppointment(AppointmentSession $session, string $state = 'registered', array $attributes = []): Appointment
{
    return Appointment::factory()->{$state}()->for(Patient::factory()->state(['name' => 'Identitas privat']))
        ->create(['appointment_session_id' => $session->id, ...$attributes]);
}

it('TC-36, D-244 (4): Admin cabang lain mendapat 404 pada aksi pendaftaran, tanpa perubahan atau identitas', function (string $method, string $routeName, string $state, array $payload) {
    $scope = idorAdminBranches();
    $appointment = idorAdminAppointment($scope['sessionB'], $state);
    $before = $appointment->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->json($method, route($routeName, $appointment), $payload)->assertNotFound()->assertDontSee('Identitas privat');
    $this->json($method, route($routeName, $appointment->id + 1000), $payload)->assertNotFound();

    expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route aksi pendaftaran Admin cabang lain');

it('TC-36, D-131, D-244 (4): Admin cabang lain mendapat 404 pada ubah jadwal pendaftaran', function () {
    $scope = idorAdminBranches();
    $appointment = idorAdminAppointment($scope['sessionB']);
    $target = AppointmentSession::factory()->create(['doctor_id' => $scope['doctorA']->id, 'branch_id' => $scope['branchA']->id]);
    $before = $appointment->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->postJson(route('staff.appointments.reschedule', $appointment), ['appointment_session_id' => $target->id])->assertNotFound();

    expect($appointment->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('TC-36, D-100, D-90, D-244 (4): Admin cabang lain mendapat 404 pada sesi, jadwal, dan pengecualian jadwal', function (string $method, string $routeName, string $modelClass, array $payload) {
    $scope = idorAdminBranches();
    $record = $modelClass === AppointmentSession::class ? $scope['sessionB']
        : $modelClass::factory()->create(['doctor_id' => $scope['doctorB']->id, 'branch_id' => $scope['branchB']->id]);
    $before = $record->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->json($method, route($routeName, $record), $payload)->assertNotFound();

    expect($record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route sesi dan jadwal Admin cabang lain');

it('TC-36, D-132, D-244 (4): Admin cabang lain mendapat 404 pada halaman dan aksi pasien petugas', function (string $method, string $routeName, array $payload) {
    $scope = idorAdminBranches();
    $patient = idorAdminAppointment($scope['sessionB'])->patient;
    $before = $patient->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->json($method, route($routeName, $patient), $payload)->assertNotFound()->assertDontSee('Identitas privat');

    expect($patient->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route halaman pasien petugas Admin cabang lain');

it('TC-36, D-85, D-244 (4): Admin cabang lain mendapat 404 pada toleransi dokter di luar cabangnya', function () {
    $scope = idorAdminBranches();
    $before = $scope['doctorB']->refresh()->getRawOriginal();

    $this->actingAs($scope['adminA'])->patch(route('staff.doctors.late-tolerance.update', $scope['doctorB']), ['late_after_minutes' => 30])->assertNotFound();

    expect($scope['doctorB']->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-36, D-153, D-148, D-244 (4): Admin cabang lain mendapat 404 pada antrean sesi cabang lain (halaman, panggil, atur urutan, polling)', function () {
    $scope = idorAdminBranches();
    $first = idorAdminAppointment($scope['sessionB'], 'registered', ['queue_number' => 1, 'sort_order' => 1]);
    $second = idorAdminAppointment($scope['sessionB'], 'registered', ['queue_number' => 2, 'sort_order' => 2]);

    $this->actingAs($scope['adminA'])->postJson(route('staff.queue.call-next', $scope['sessionB']))->assertNotFound()->assertDontSee('Identitas privat');
    $this->postJson(route('staff.queue.reorder', $scope['sessionB']), ['ordered_appointment_ids' => [$second->id, $first->id], 'reason' => 'Dicoba'])->assertNotFound();
    $this->getJson(route('polling.staff.sessions.queue', $scope['sessionB']))->assertNotFound()->assertDontSee('Identitas privat');
    $this->get(route('staff.queue.show', ['session_id' => $scope['sessionB']->id]))->assertNotFound();

    expect($scope['sessionB']->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('TC-36, ACCESS-08, D-242 (3a), D-244 (2): Admin cabang lain mendapat 404 pada ubah cabang, tanpa perubahan atau audit', function (string $routeName, string $method, array $payload) {
    $clinic = Clinic::factory()->create();
    $own = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $foreign = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();
    $before = $foreign->refresh()->getRawOriginal();

    $this->actingAs($admin)->json($method, route($routeName, $foreign), ['name' => 'Dicoba ubah'])->assertNotFound();

    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route cabang admin berparameter');

it('TC-36, D-242 (3b), D-244 (2): Admin cabang lain mendapat 404 pada aktif/nonaktif praktik dokter di cabang lain, tanpa perubahan atau audit', function () {
    $clinic = Clinic::factory()->create();
    $own = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $foreign = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $doctor = Doctor::factory()->create();
    $pair = DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $foreign->id]);
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();

    $this->actingAs($admin)->patchJson("/admin/doctors/{$doctor->id}/branches/{$foreign->id}/status", ['is_active' => false])->assertNotFound();
    $this->patchJson("/admin/doctors/{$doctor->id}/branches/{$own->id}/status", ['is_active' => false])->assertNotFound();

    expect($pair->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

dataset('route akun Admin cabang lain', [
    'buat kode reset password' => ['POST', 'admin.users.password-reset.store', ['verification_method' => 'KTP asli', 'reason' => 'Dicoba reset']],
    'ubah status akun' => ['PATCH', 'admin.users.status.update', ['account_status' => 'inactive']],
]);

it('TC-36, D-242 (3c), D-244 (2): Admin cabang lain mendapat 404 pada reset password dan status akun dokter/asisten di luar cabangnya, tanpa perubahan atau audit', function (string $method, string $routeName, array $payload) {
    $clinic = Clinic::factory()->create();
    $own = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $foreign = Branch::factory()->create(['clinic_id' => $clinic->id]);
    $doctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $foreign->id]);
    $assistant = User::factory()->create();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $foreign->id, 'assistant_user_id' => $assistant->id, 'status' => 'active']);
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();

    foreach ([$doctor->user, $assistant] as $target) {
        $this->actingAs($admin)->json($method, route($routeName, $target), $payload)->assertNotFound();
        expect($target->refresh()->account_status)->toBe(AccountStatus::Active);
    }
    $this->assertDatabaseCount('manual_password_resets', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with('route akun Admin cabang lain');

dataset('route WhatsApp cabang berparameter', [
    'QR cabang' => ['GET', 'admin.whatsapp.branches.qr'],
    'hubungkan cabang' => ['POST', 'admin.whatsapp.branches.connect'],
    'sambung ulang cabang' => ['POST', 'admin.whatsapp.branches.reset'],
    'hapus sesi cabang' => ['DELETE', 'admin.whatsapp.branches.destroy'],
]);

it('TC-36, D-880: Admin cabang lain dan ID cabang hilang memberi 404 pada rute WhatsApp cabang, tanpa nama cabang, panggilan layanan, atau audit', function (string $method, string $routeName) {
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21']);
    Http::preventStrayRequests();
    Http::fake();
    $clinic = Clinic::factory()->create();
    $own = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Milik Sendiri']);
    $foreign = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Asing Rahasia']);
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();

    foreach ([$foreign->id, $foreign->id + 1000] as $branchId) {
        $response = $this->actingAs($admin)->call($method, route($routeName, ['branch' => $branchId]))->assertNotFound();
        expect($response->getContent())->not->toContain('Cabang Asing Rahasia');
    }

    Http::assertNothingSent();
    $this->assertDatabaseCount('activity_log', 0);
})->with('route WhatsApp cabang berparameter');

dataset('route pesan WhatsApp berparameter', [
    'Kirim sekarang' => ['POST', 'admin.whatsapp.queue.send-now'],
    'Kirim ulang' => ['POST', 'admin.whatsapp.queue.resend'],
]);

it('TC-36, D-902: pesan cabang asing dan UUID hilang sama-sama 404 tanpa identitas atau efek samping', function (string $method, string $routeName) {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00 UTC'));
    Http::preventStrayRequests();
    Http::fake();
    Queue::fake();
    $scenario = WhatsappScenario::make();
    $scenario->branch->update(['name' => 'Cabang Asing Rahasia']);
    $link = $scenario->link(['sender' => 'main']);
    $own = Branch::factory()->create(['name' => 'Cabang Padang']);
    $admin = User::factory()->withCurrentConsent()->adminOf($own)->create();

    foreach ([$link->request_id, (string) Str::uuid()] as $id) {
        $response = $this->actingAs($admin)->call($method, route($routeName, ['message' => $id]))->assertNotFound();
        expect($response->getContent())->not->toContain('Cabang Asing Rahasia')
            ->not->toContain('Budi Santoso');
    }

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
})->with('route pesan WhatsApp berparameter');
