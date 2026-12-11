<?php

use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    // D-266: pendaftar walk-in = asisten dokter (dokter tidak mendaftarkan walk-in).
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->staff = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Petugas Rina']);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00', 'capacity' => 3,
    ]);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah', 'phone' => '6281234567890',
        'nik' => '1234567890123456', 'address' => 'Alamat privat']);
    $this->payload = ['patient_mode' => 'existing', 'patient_id' => $this->patient->id,
        'appointment_session_id' => $this->session->id, 'identity_verified' => true];
});

dataset('endpoint walk-in', [
    ['GET', '/staff/walk-in/create'], ['GET', '/staff/walk-in/patients?q=Siti'],
    ['GET', '/staff/walk-in/accounts?q=Siti'], ['POST', '/staff/walk-in'],
]);

it('D-128: tamu harus login pada setiap endpoint', function (string $method, string $url) {
    $this->call($method, $url)->assertRedirect(route('login'));
})->with('endpoint walk-in');

it('D-62/64/128: gerbang password dan consent tetap berlaku', function (string $gate, string $method, string $url) {
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    $this->actingAs($this->staff)->call($method, $url)->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent'])->with('endpoint walk-in');

it('D-128: kedua permission wajib termasuk Superadmin dan role saja tidak cukup', function (string $permission, string $method, string $url) {
    Role::findByName('superadmin')->revokePermissionTo($permission);
    $user = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($user)->call($method, $url, $this->payload)->assertForbidden();
})->with(['appointments.manage', 'patients.manage'])->with('endpoint walk-in');

it('D-128: pasien dan admin tanpa izin ditolak', function (string $role, string $method, string $url) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    $this->actingAs($user)->call($method, $url, $this->payload)->assertForbidden();
})->with(['patient', 'admin'])->with('endpoint walk-in');

it('D-128: halaman memuat jadwal scope tanpa permission jadwal dan whitelist pasien terpilih', function () {
    Role::findByName('assistant')->revokePermissionTo('schedules.manage');
    $other = AppointmentSession::factory()->create(['starts_at' => $this->session->starts_at, 'ends_at' => $this->session->ends_at]);
    Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    $this->actingAs($this->staff)->get('/staff/walk-in/create?patient_id='.$this->patient->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
            ->where('branches', [['id' => $this->branch->id, 'name' => $this->branch->name, 'timezone' => 'Asia/Jakarta']])
            ->where('doctors', [['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name, 'remaining_capacity' => 2]])
            ->where('filters', ['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-10'])
            ->where('bookingWindow', ['min_date' => '2036-11-10', 'max_date' => '2037-11-10', 'branch_timezone' => 'Asia/Jakarta', 'horizon_months' => 12])
            ->has('dates', 366)->has('sessions', 1)->where('sessions.0.id', $this->session->id)
            ->where('selectedPatient.id', $this->patient->id)->missing('selectedPatient.nik')->missing('selectedPatient.address')
            ->has('activeAppointments', 1)->where('activeAppointments.0.patient_id', $this->patient->id)
            ->where('bookingRules', ['self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes')])
            // D-129 butir 2d: opsi hubungan keluarga untuk mode "Tambah ke akun keluarga", bentuk sama FamilyMemberController (tanpa Self).
            ->where('familyRelationships', [
                ['value' => 'child', 'label' => 'Anak'], ['value' => 'spouse', 'label' => 'Pasangan'],
                ['value' => 'parent', 'label' => 'Orang tua'], ['value' => 'other', 'label' => 'Lainnya'],
            ])
            ->where('server_time', '2036-11-10T00:00:00.000000Z')->missingFlash('toast')->missingFlash('walkInBooking'));
});

it('D-128: direktori seluruh klinik dicari dengan nama HP RM NIK tanpa harus ada riwayat praktik', function (string $query) {
    $owner = User::factory()->create(['name' => 'Pemilik Keluarga', 'phone' => '6281234567891'])->assignRole('patient');
    $this->patient->update(['account_user_id' => $owner->id, 'relationship_to_account' => 'child']);
    $response = $this->actingAs($this->staff)->getJson('/staff/walk-in/patients?'.http_build_query(['q' => $query === 'RM' ? $this->patient->medical_record_number : $query]))
        ->assertOk()->assertExactJson(['data' => [[
            'id' => $this->patient->id, 'name' => 'Siti Aminah', 'medical_record_number' => $this->patient->medical_record_number,
            'phone' => '6281234567890', 'account_user_id' => $owner->id, 'relationship_to_account' => 'child',
            'relationship_label' => 'Anak', 'account_name' => 'Pemilik Keluarga', 'account_phone' => '6281234567891',
        ]]]);
    $response->assertDontSee('Alamat privat')->assertDontSee('1234567890123456');
})->with(['Siti', '0812 3456 7890', '+62 812 3456 7890', '081234567891', 'RM', '1234567890123456']);

it('D-128: q wajib 2 sampai 150 karakter dan wildcard nama adalah literal', function (mixed $query) {
    $this->actingAs($this->staff)->getJson('/staff/walk-in/patients?'.http_build_query(['q' => $query]))
        ->assertUnprocessable()->assertJsonValidationErrors('q');
})->with([null, '', 'x', '  ', str_repeat('x', 151), [['x', 'y']]]);

it('D-128: pencarian nama trim literal dan batas 20 diterapkan setelah pencarian', function () {
    Patient::factory()->count(22)->create(['name' => 'Nama Sama']);
    $this->actingAs($this->staff)->getJson('/staff/walk-in/patients?q=Nama%20Sama')->assertOk()->assertJsonCount(20, 'data');
    $literal = Patient::factory()->create(['name' => 'Siti %_ unik']);
    $this->getJson('/staff/walk-in/patients?'.http_build_query(['q' => '  %_  ']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $literal->id);
});

it('D-128: akun dicari global hanya Active ber-role patient dan response tiga field', function (string $query) {
    $owner = User::factory()->create(['name' => 'Keluarga Unik', 'phone' => '6281112345678'])->assignRole('patient');
    User::factory()->create(['name' => 'Keluarga Nonaktif', 'account_status' => AccountStatus::Inactive])->assignRole('patient');
    User::factory()->create(['name' => 'Keluarga Petugas'])->assignRole('doctor');
    $this->actingAs($this->staff)->getJson('/staff/walk-in/accounts?'.http_build_query(['q' => $query]))->assertOk()
        ->assertExactJson(['data' => [['id' => $owner->id, 'name' => 'Keluarga Unik', 'phone' => '6281112345678']]]);
})->with(['Keluarga', '081112345678']);

it('D-128: tanpa praktik operable tidak membuka direktori atau pasien terpilih', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo(['appointments.manage', 'patients.manage']);
    $this->actingAs($user)->getJson('/staff/walk-in/patients?q=Siti')->assertExactJson(['data' => []]);
    $this->getJson('/staff/walk-in/accounts?q=Siti')->assertExactJson(['data' => []]);
    $this->get('/staff/walk-in/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
        ->where('branches', [])->where('doctors', [])->where('sessions', [])->where('selectedPatient', null));
    $this->get('/staff/walk-in/create?patient_id='.$this->patient->id)->assertNotFound();
    $this->postJson('/staff/walk-in', $this->payload)->assertNotFound();
});

it('D-128: asisten hanya melihat pasangan tepat dan pencabutan menutup direktori segera', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $foreign = DoctorBranch::factory()->create();
    $this->actingAs($assistant)->get('/staff/walk-in/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')->has('branches', 1)->has('doctors', 1));
    $this->get('/staff/walk-in/create?doctor_id='.$foreign->doctor_id)->assertNotFound();
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => AssignmentStatus::Revoked]);
    // Tetap lolos gerbang onboarding agar penolakan berasal dari scope walk-in.
    $foreign->doctor->update(['is_active' => false]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id, 'doctor_id' => $foreign->doctor_id,
        'branch_id' => $foreign->branch_id, 'status' => AssignmentStatus::Active]);
    $this->getJson('/staff/walk-in/patients?q=Siti')->assertExactJson(['data' => []]);
    $this->postJson('/staff/walk-in', $this->payload)->assertNotFound();
});

it('D-128, D-232: praktik nonaktif tidak membuka direktori dokter; Superadmin tetap boleh mencari tetapi pendaftaran baru ditolak', function (string $inactive) {
    $this->{$inactive}->update(['is_active' => false]);
    $this->actingAs($this->staff)->getJson('/staff/walk-in/patients?q=Siti')->assertExactJson(['data' => []]);
    $user = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($user)->getJson('/staff/walk-in/patients?q=Siti')->assertJsonPath('data.0.id', $this->patient->id);
    $this->postJson('/staff/walk-in', $this->payload)->assertUnprocessable()->assertJsonValidationErrors(['appointment_session_id' => 'Sesi ini sudah ditutup']);
    $this->assertDatabaseCount('appointments', 0);
})->with(['doctor', 'branch', 'practice']);

it('D-128: empat jalur memanggil Action dengan aktor dan sesi tanpa membocorkan kredensial', function (string $mode) {
    Notification::fake();
    $owner = User::factory()->patientWithSelfProfile()->create();
    $ownerBefore = $owner->refresh()->getRawOriginal();
    $payload = ['appointment_session_id' => $this->session->id, 'identity_verified' => true, 'patient_mode' => $mode];
    $payload += match ($mode) {
        'existing' => ['patient_id' => $this->patient->id],
        'temporary_account' => ['name' => 'Akun Baru', 'phone' => '081255551111'],
        'offline' => ['name' => 'Pasien Offline', 'phone' => '081255551111', 'nik' => '1111222233334444', 'birth_date' => '2001-01-02', 'gender' => 'female', 'address' => 'Alamat baru'],
        'family_member' => ['name' => 'Anggota Baru', 'account_user_id' => $owner->id],
    };
    $response = $this->actingAs($this->staff)->postJson('/staff/walk-in', $payload + ['created_by_user_id' => $owner->id, 'status' => 'cancelled', 'queue_number' => 99, 'password' => 'sisipan'])
        ->assertCreated()->assertJsonPath('booking.appointment.status', 'registered')->assertJsonPath('booking.appointment.queue_number', 1)
        ->assertJsonPath('booking.appointment.created_by_name', 'Petugas Rina')->assertJsonPath('booking.session.remaining_capacity', 2)
        ->assertJsonPath('booking.session.queue_version', 1)->assertJsonCount(1, 'booking.queue')->assertJsonPath('booking.queue.0.is_new', true)
        ->assertJsonPath('booking.temporary_account_message', $mode === 'temporary_account' ? 'Minta pasien login dan mengganti password sekarang di klinik.' : null);
    $appointment = Appointment::query()->sole();
    $patient = $appointment->patient;
    expect($appointment->created_by_user_id)->toBe($this->staff->id)->and($appointment->source->value)->toBe('offline')
        ->and($patient->created_by_user_id)->toBe($mode === 'existing' ? $this->patient->created_by_user_id : $this->staff->id)
        ->and($owner->fresh()->getRawOriginal())->toBe($ownerBefore);
    if ($mode === 'temporary_account') {
        expect($patient->accountUser->must_change_password)->toBeTrue()->and($patient->relationship_to_account->value)->toBe('self');
        $this->assertDatabaseHas('activity_log', ['description' => 'create_temporary_account', 'causer_id' => $this->staff->id]);
        $this->assertDatabaseMissing('consents', ['user_id' => $patient->account_user_id]);
    }
    if ($mode === 'offline') {
        expect($patient->account_user_id)->toBeNull()->and($patient->phone)->toBe('6281255551111')->and($patient->nik)->toBe('1111222233334444');
    }
    if ($mode === 'family_member') {
        expect($patient->account_user_id)->toBe($owner->id)->and($patient->relationship_to_account->value)->toBe('other')->and($patient->phone)->toBeNull();
    }
    $response->assertJsonMissingPath('booking.appointment.phone')->assertJsonMissingPath('booking.appointment.nik')
        ->assertDontSee('sisipan')->assertJsonMissingPath('booking.password');
    Notification::assertNothingSent();
})->with(['existing', 'temporary_account', 'offline', 'family_member']);

it('domains/04-booking/ui.md §3.4, D-128: flash sukses memuat antrean termasuk cancelled dan hanya baris baru disorot tanpa toast', function () {
    $oldPatient = Patient::factory()->create(['name' => 'Pasien Antrean']);
    $old = Appointment::factory()->registered()->create(['patient_id' => $oldPatient->id, 'appointment_session_id' => $this->session->id,
        'queue_number' => 1, 'sort_order' => 1, 'status' => AppointmentStatus::Cancelled]);
    $foreign = Appointment::factory()->registered()->create();
    $response = $this->actingAs($this->staff)->post('/staff/walk-in', $this->payload)->assertSessionHasNoErrors()->assertInertiaFlashMissing('toast');
    $appointment = Appointment::query()->where('patient_id', $this->patient->id)->sole();
    $url = route('staff.walk-in.create', ['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-10', 'patient_id' => $this->patient->id]);
    $response->assertRedirect($url);
    $pageResponse = $this->get($url)->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
        ->hasFlash('walkInBooking.queue', [
            ['id' => $old->id, 'queue_number' => 1, 'patient_name' => 'Pasien Antrean', 'status' => 'cancelled', 'status_label' => 'Dibatalkan', 'is_new' => false],
            ['id' => $appointment->id, 'queue_number' => 2, 'patient_name' => 'Siti Aminah', 'status' => 'registered', 'status_label' => 'Terdaftar', 'is_new' => true],
        ])->hasFlash('walkInBooking.appointment.medical_record_number', $this->patient->medical_record_number)
        ->hasFlash('walkInBooking.temporary_account_message', null)->missingFlash('toast'));
    expect(array_keys($pageResponse->viewData('page')['flash']['walkInBooking']))->toBe(['appointment', 'session', 'queue', 'temporary_account_message']);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->missingFlash('walkInBooking'));
});

it('BOOK-18, D-128: kuota penuh JSON422 membawa alternatif dan Inertia flash validasi standar', function () {
    $this->session->update(['capacity' => 0]);
    $alternative = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-11 01:00:00', 'ends_at' => '2036-11-11 02:00:00', 'capacity' => 2]);
    $message = 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.';
    $response = $this->actingAs($this->staff)->postJson('/staff/walk-in', $this->payload)->assertUnprocessable()
        ->assertJsonPath('errors.appointment_session_id', [$message])->assertJsonPath('alternativeSessions.0.id', $alternative->id)
        ->assertJsonPath('alternativeSessions.0.remaining_capacity', 2)->assertJsonMissingPath('alternativeSessions.0.queue_version');
    expect(array_keys($response->json('alternativeSessions.0')))->toBe([
        'id', 'doctor_id', 'branch_id', 'starts_at', 'ends_at', 'state', 'capacity', 'filled_capacity', 'remaining_capacity',
        'doctor_name', 'branch_name', 'branch_timezone', 'state_label', 'is_running', 'is_finished', 'is_full', 'can_book',
    ]);
    $this->from('/staff/walk-in/create')->post('/staff/walk-in', $this->payload)->assertRedirect('/staff/walk-in/create')
        ->assertSessionHasErrors(['appointment_session_id' => $message])->assertInertiaFlashMissing('walkInBooking');
    $this->get('/staff/walk-in/create')->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
        ->hasFlash('walkInAlternatives.0.id', $alternative->id)->missingFlash('toast'));
    $this->assertDatabaseCount('appointments', 0);
});

it('BOOK-18, D-128, domains/04-booking/backend.md §7: kuota penuh tanpa sesi alternatif — 422 memuat pesan persis, daftar alternatif kosong di JSON dan di flash Inertia', function () {
    $this->session->update(['capacity' => 0]);
    $message = 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.';
    $this->actingAs($this->staff)->postJson('/staff/walk-in', $this->payload)->assertUnprocessable()
        ->assertJsonPath('errors.appointment_session_id', [$message])->assertJsonPath('alternativeSessions', []);
    $this->from('/staff/walk-in/create')->post('/staff/walk-in', $this->payload)->assertRedirect('/staff/walk-in/create')
        ->assertSessionHasErrors(['appointment_session_id' => $message]);
    $this->get('/staff/walk-in/create')->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
        ->hasFlash('walkInAlternatives', [])->missingFlash('toast'));
    $this->assertDatabaseCount('appointments', 0);
});

it('D-127/128: kegagalan booking membatalkan akun pasien nomor dan audit pada semua mode baru', function (string $mode, string $failure) {
    $owner = User::factory()->create()->assignRole('patient');
    $counts = [User::query()->count(), Patient::query()->count()];
    // D-547: pasien factory di persiapan ikut memesan No. RM; yang dijaga: booking gagal tidak mengubah deret nomor.
    $sequences = DB::table('number_sequences')->orderBy('key')->get()->toJson();
    $payload = ['appointment_session_id' => $this->session->id, 'identity_verified' => true, 'patient_mode' => $mode, 'name' => 'Pasien rollback'];
    $payload += $mode === 'family_member' ? ['account_user_id' => $owner->id] : ['phone' => '081255551111'];
    if ($failure === 'full') {
        $this->session->update(['capacity' => 0]);
        $this->actingAs($this->staff)->postJson('/staff/walk-in', $payload)->assertUnprocessable()->assertJsonPath('alternativeSessions', []);
    } else {
        Event::listen('eloquent.created: '.AppointmentEvent::class, fn () => throw new RuntimeException('Gagal menyimpan event'));
        try {
            $this->withoutExceptionHandling();
            expect(fn () => $this->actingAs($this->staff)->postJson('/staff/walk-in', $payload))->toThrow(RuntimeException::class, 'Gagal menyimpan event');
        } finally {
            Event::forget('eloquent.created: '.AppointmentEvent::class);
        }
    }
    expect(User::query()->count())->toBe($counts[0])->and(Patient::query()->count())->toBe($counts[1])
        ->and($this->session->fresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('activity_log', 0);
    // domains/04-booking/data.md §2 butir 5, domains/06-clinical-records/data.md §2 (No. RM): nomor ikut batal bila booking gagal.
    expect(DB::table('number_sequences')->orderBy('key')->get()->toJson())->toBe($sequences);
})->with(['temporary_account', 'offline', 'family_member'])->with(['full', 'event']);

it('D-128: input wajib format dan identitas checked divalidasi sebelum penulisan', function (array $changes, string $field) {
    $this->actingAs($this->staff)->postJson('/staff/walk-in', array_replace($this->payload, $changes))->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('appointments', 0);
})->with([
    [['patient_mode' => null], 'patient_mode'], [['patient_mode' => 'invalid'], 'patient_mode'],
    [['patient_id' => null], 'patient_id'], [['patient_id' => 'abc'], 'patient_id'],
    [['appointment_session_id' => null], 'appointment_session_id'], [['appointment_session_id' => 'abc'], 'appointment_session_id'],
    [['identity_verified' => false], 'identity_verified'], [['identity_verified' => null], 'identity_verified'],
    [['name' => 'Tidak relevan'], 'name'],
]);

it('D-128: validasi mode baru mengikuti D-127 dan ID akun bukan pasien aktif ditolak', function (string $problem, int $status, string $field) {
    $payload = ['patient_mode' => 'family_member', 'name' => 'Anggota baru', 'appointment_session_id' => $this->session->id, 'identity_verified' => true];
    $owner = User::factory()->create()->assignRole('patient');
    $payload['account_user_id'] = $owner->id;
    match ($problem) {
        'inactive' => $owner->update(['account_status' => AccountStatus::Inactive]),
        'role' => $owner->removeRole('patient'),
        'missing' => $payload['account_user_id'] = 99999999,
        'self' => $payload['relationship_to_account'] = 'self',
        'nik' => $payload['nik'] = '123',
        'birth_date' => $payload['birth_date'] = '2001-99-99',
        'phone' => $payload['phone'] = '081234567890',
        'name' => $payload['name'] = null,
    };
    $response = $this->actingAs($this->staff)->postJson('/staff/walk-in', $payload)->assertStatus($status);
    if ($status === 422) {
        $response->assertJsonValidationErrors($field);
    }
    $this->assertDatabaseCount('appointments', 0);
})->with([['inactive', 404, ''], ['role', 404, ''], ['missing', 404, ''], ['self', 422, 'relationship_to_account'],
    ['nik', 422, 'nik'], ['birth_date', 422, 'birth_date'], ['phone', 422, 'phone'], ['name', 422, 'name']]);

it('domains/04-booking/data.md §3, D-128: SELECT pertama dalam transaksi HTTP mengunci sesi sebelum membaca pasien', function () {
    $queries = [];
    $baselineLevel = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$queries, $baselineLevel): void {
        if (DB::transactionLevel() > $baselineLevel && str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    $this->actingAs($this->staff)->postJson('/staff/walk-in', $this->payload)->assertCreated();
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
});

it('D-128: endpoint akun juga memerlukan q valid dan membatasi hasil berurutan 20', function () {
    $this->actingAs($this->staff)->getJson('/staff/walk-in/accounts')->assertUnprocessable()->assertJsonValidationErrors('q');
    User::factory()->count(22)->create(['name' => 'Keluarga Serupa'])->each(fn (User $user) => $user->assignRole('patient'));
    $response = $this->getJson('/staff/walk-in/accounts?q=Keluarga%20Serupa')->assertJsonCount(20, 'data');
    $ids = array_column($response->json('data'), 'id');
    $ordered = $ids;
    sort($ordered);
    expect($ids)->toBe($ordered);
});

it('D-128: gerbang onboarding mendahului pencarian dan penulisan walk-in', function () {
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id]);
    $this->actingAs($assistant)->get('/staff/walk-in/create')->assertRedirect(route('staff.onboarding.show', $assignment));
    $this->getJson('/staff/walk-in/patients?q=Siti')->assertRedirect(route('staff.onboarding.show', $assignment));
    $this->postJson('/staff/walk-in', $this->payload)->assertForbidden();
});

it('D-128: format filter salah 422 dan tanggal harus dalam jendela booking', function (array $query, string $field) {
    $this->actingAs($this->staff)->getJson('/staff/walk-in/create?'.http_build_query($query))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([[['date' => '2036-99-99'], 'date'], [['date' => '2036-11-09'], 'date'], [['date' => '2037-11-11'], 'date'],
    [['branch_id' => 'abc'], 'branch_id'], [['doctor_id' => 'abc'], 'doctor_id'], [['patient_id' => 'abc'], 'patient_id']]);
