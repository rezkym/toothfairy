<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->doctor = Doctor::factory()->create(['display_name' => 'drg. Rina']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00', 'capacity' => 3,
    ]);
});

dataset('endpoint booking online', [
    'halaman booking' => ['GET', '/booking'],
    'kirim pendaftaran' => ['POST', '/appointments'],
]);

it('D-117: tamu harus masuk pada setiap endpoint booking', function (string $method, string $path) {
    $this->call($method, $path)->assertRedirect(route('login'));
    $this->assertDatabaseCount('appointments', 0);
})->with('endpoint booking online');

it('AUTH-07, D-62/117: setiap endpoint booking terkunci oleh password sementara', function (string $method, string $path) {
    $this->owner->update(['must_change_password' => true]);
    $this->actingAs($this->owner)->call($method, $path)->assertRedirect(route('temporary-password.edit'));
    $this->assertDatabaseCount('appointments', 0);
})->with('endpoint booking online');

it('TC-53, D-64/117: setiap endpoint booking memerlukan persetujuan terkini', function (string $method, string $path) {
    $owner = User::factory()->patientWithSelfProfile()->create();
    $this->actingAs($owner)->call($method, $path)->assertRedirect(route('consent.edit'));
    $this->assertDatabaseCount('appointments', 0);
})->with('endpoint booking online');

it('D-117: setiap endpoint memerlukan role patient dan permission tanpa bypass Superadmin', function (string $method, string $path) {
    foreach (['admin', 'doctor', 'assistant', 'superadmin', null] as $roleName) {
        $factory = $roleName === 'assistant' ? User::factory()->assistantOf($this->doctor, $this->branch) : User::factory();
        $user = $factory->withCurrentConsent()->create();
        if ($roleName !== null) {
            $user->assignRole($roleName);
        }
        $user->givePermissionTo('appointments.book-own');
        $this->actingAs($user)->call($method, $path, [
            'patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id,
        ])->assertForbidden();
    }
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $this->actingAs($this->owner->fresh())->call($method, $path, [
        'patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id,
    ])->assertForbidden();
    $this->assertDatabaseCount('appointments', 0);
})->with('endpoint booking online');

it('BOOK-01/19, D-105/117: halaman mengirim kontrak whitelist keluarga dan jadwal tanpa identitas akun lain', function () {
    $family = Patient::factory()->create([
        'account_user_id' => $this->owner->id, 'name' => 'Dodi Aminah', 'relationship_to_account' => FamilyRelationship::Child,
        'nik' => '1234567890123456', 'address' => 'Alamat privat',
    ]);
    $stranger = Patient::factory()->create(['name' => 'Pasien Rahasia']);
    Appointment::factory()->create(['appointment_session_id' => $this->session->id, 'patient_id' => $stranger->id]);
    config(['clinic.self_cancellation_cutoff_minutes' => 75]);

    $response = $this->actingAs($this->owner)->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/booking/create')
        ->where('familyMembers', [
            ['id' => $this->patient->id, 'name' => $this->patient->name, 'medical_record_number' => $this->patient->medical_record_number,
                'relationship_to_account' => 'self', 'relationship_label' => 'Diri sendiri'],
            ['id' => $family->id, 'name' => 'Dodi Aminah', 'medical_record_number' => $family->medical_record_number,
                'relationship_to_account' => 'child', 'relationship_label' => 'Anak'],
        ])->where('defaultPatientId', $this->patient->id)
        ->where('bookingRules', ['self_cancellation_cutoff_minutes' => 75])
        ->where('branches', [['id' => $this->branch->id, 'name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']])
        ->where('doctors', [['id' => $this->doctor->id, 'display_name' => 'drg. Rina', 'remaining_capacity' => 2]])
        ->where('filters', ['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-10'])
        ->where('bookingWindow', ['min_date' => '2036-11-10', 'max_date' => '2037-11-10', 'branch_timezone' => 'Asia/Jakarta', 'horizon_months' => 12])
        ->has('dates', 366)->where('dates.0', ['date' => '2036-11-10', 'has_sessions' => true, 'remaining_capacity' => 2])
        ->where('sessions', [[
            'id' => $this->session->id, 'doctor_id' => $this->doctor->id, 'doctor_name' => 'drg. Rina',
            'branch_id' => $this->branch->id, 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
            'capacity' => 3, 'remaining_capacity' => 2, 'is_full' => false,
            'state' => 'open', 'state_label' => 'Dibuka', 'is_running' => false, 'is_finished' => false,
            'can_book' => true, 'queue_version' => 0,
        ]])->where('activeAppointments', [])->where('server_time', '2036-11-10T00:00:00.000000Z')
        ->missing('auth.user.password')->missing('auth.user.remember_token')->missingFlash('booking')->missingFlash('toast'));
    $response->assertDontSee('Pasien Rahasia')->assertDontSee('Alamat privat')->assertDontSee('1234567890123456');
    expect(Route::getRoutes()->getByName('patient.booking.create')?->uri())->toBe('booking')
        ->and(Route::getRoutes()->getByName('patient.appointments.store')?->uri())->toBe('appointments');
});

it('BOOK-19, D-117: self didahulukan meskipun ID lebih besar dan fallback pasien pertama atau null', function () {
    $owner = User::factory()->withCurrentConsent()->create();
    $owner->assignRole('patient');
    $first = Patient::factory()->create(['account_user_id' => $owner->id]);
    $self = Patient::factory()->create(['account_user_id' => $owner->id, 'relationship_to_account' => FamilyRelationship::Self]);
    $this->actingAs($owner)->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/booking/create')->where('defaultPatientId', $self->id)
        ->where('familyMembers.0.id', $self->id)->where('familyMembers.1.id', $first->id));
    $self->update(['account_user_id' => null]);
    $this->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page->where('defaultPatientId', $first->id));
    $first->update(['account_user_id' => null]);
    $this->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page->where('defaultPatientId', null)->where('familyMembers', []));
});

// D-639: penanda duplikat mengikuti pendaftaran aktif BOOK-03 (tujuh status, Tidak Hadir ikut), sedangkan sisa kuota mengikuti pemakai kuota
// (Tidak Hadir tidak): menggantikan harapan lama yang memakai `consumesCapacity()` untuk keduanya (remaining_capacity -5 menjadi -4).
it('BOOK-03/19, D-117, D-639: penanda duplikat hanya milik keluarga pada sesi tampil dan seluruh status pendaftaran aktif', function () {
    $expected = [];
    foreach (AppointmentStatus::cases() as $status) {
        $appointment = Appointment::factory()->create([
            'patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id, 'status' => $status,
        ]);
        if ($status->occupiesSameSession()) {
            $expected[] = ['id' => $appointment->id, 'patient_id' => $this->patient->id,
                'appointment_session_id' => $this->session->id, 'status' => $status->value, 'status_label' => $status->label()];
        }
    }
    Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    Appointment::factory()->create(['patient_id' => $this->patient->id]);

    $this->actingAs($this->owner)->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/booking/create')->where('activeAppointments', $expected)
        ->where('sessions.0.remaining_capacity', -4)->where('sessions.0.is_full', true)->where('sessions.0.can_book', false));
});

it('BOOK-01, D-105/117: filter cabang dokter tanggal identik jadwal publik dan daftar kosong tetap jelas', function () {
    $otherBranch = Branch::factory()->create(['timezone' => 'Asia/Makassar']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $later = AppointmentSession::factory()->create([
        'branch_id' => $otherBranch->id, 'doctor_id' => $this->doctor->id,
        'starts_at' => '2036-11-11 00:00:00', 'ends_at' => '2036-11-11 01:00:00', 'state' => SessionState::Closed,
    ]);
    $query = http_build_query(['branch_id' => $otherBranch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-11']);
    $this->actingAs($this->owner)->get('/booking?'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/booking/create')->where('filters.date', '2036-11-11')
        ->where('bookingWindow.branch_timezone', 'Asia/Makassar')->has('sessions', 1)->where('sessions.0.id', $later->id)
        ->where('sessions.0.state', 'closed')->where('sessions.0.can_book', false)
        ->where('dates.1', ['date' => '2036-11-11', 'has_sessions' => true, 'remaining_capacity' => 0]));
    Branch::query()->update(['is_active' => false]);
    $this->get('/booking')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('branches', [])->where('doctors', [])->where('dates', [])->where('sessions', [])
        ->where('filters.branch_id', null)->where('filters.doctor_id', null)->where('activeAppointments', []));
});

it('D-105/117: query salah atau tanggal di luar horizon ditolak tanpa penulisan', function () {
    $this->actingAs($this->owner);
    foreach ([['branch_id', 'abc'], ['doctor_id', []], ['date', 'bukan-tanggal'], ['date', '2036-11-09'], ['date', '2037-11-11']] as [$field, $value]) {
        $this->getJson('/booking?'.http_build_query([$field => $value === [] ? ['sisipan'] : $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }
    $this->assertDatabaseCount('appointments', 0);
});

it('D-105/117: daftar booking memakai satu SELECT sesi dengan COUNT dan jumlah query tetap ketika sesi bertambah', function () {
    Model::preventLazyLoading();
    $this->actingAs($this->owner);
    // Kedua ukuran dibandingkan sesudah cache izin/shared user dimuat pada request pertama.
    $this->get('/booking')->assertOk();
    $measure = function (): array {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->get('/booking')->assertOk();

            return DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
    };
    $firstQueries = $measure();
    AppointmentSession::factory()->count(10)->sequence(fn (Sequence $sequence): array => [
        'starts_at' => now()->addDay()->addMinutes($sequence->index * 30),
        'ends_at' => now()->addDay()->addMinutes(($sequence->index + 1) * 30),
    ])->create(['branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id]);
    $manyQueries = $measure();
    $sessionQueries = collect($manyQueries)->filter(fn (array $query): bool => str_starts_with($query['query'], 'select')
        && str_contains($query['query'], 'from `appointment_sessions`'));
    expect(count($manyQueries))->toBe(count($firstQueries))
        ->and($sessionQueries)->toHaveCount(1)
        ->and($sessionQueries->first()['query'])->toContain('count(*)', 'filled_capacity');
});

it('BOOK-06/14/19, D-116/117: simpan pasien terpilih lewat Action lalu flash ringkasan dan kuota terbaru tanpa toast', function (bool $isFamily) {
    Notification::fake();
    $patient = $isFamily ? Patient::factory()->create([
        'account_user_id' => $this->owner->id, 'name' => 'Dodi Aminah', 'relationship_to_account' => FamilyRelationship::Child,
    ]) : $this->patient;
    $response = $this->actingAs($this->owner)->post('/appointments', [
        'patient_id' => (string) $patient->id, 'appointment_session_id' => (string) $this->session->id,
        'status' => 'registered', 'queue_number' => 99, 'created_by_user_id' => $this->doctor->user_id,
        'source' => 'offline', 'reference_number' => 'SISIPAN',
    ])->assertSessionHasNoErrors();
    $appointment = Appointment::query()->sole();
    $target = route('patient.booking.create', [
        'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'date' => '2036-11-10',
    ]);
    $response->assertRedirect($target)->assertInertiaFlashMissing('toast');
    expect($appointment->patient_id)->toBe($patient->id)->and($appointment->created_by_user_id)->toBe($this->owner->id)
        ->and($appointment->status)->toBe(AppointmentStatus::PendingApproval)->and($appointment->source->value)->toBe('online')
        ->and($appointment->reference_number)->toBe('BK-20361110-0001')->and($appointment->queue_number)->toBeNull()
        ->and($this->session->refresh()->queue_version)->toBe(1);
    $this->assertDatabaseHas('appointment_events', ['appointment_id' => $appointment->id, 'actor_user_id' => $this->owner->id, 'to_status' => 'pending_approval']);
    $page = $this->get($target)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('patient/booking/create')->missingFlash('toast')
        ->hasFlash('booking.appointment', [
            'id' => $appointment->id, 'reference_number' => 'BK-20361110-0001',
            'patient_id' => $patient->id, 'patient_name' => $patient->name, 'doctor_name' => 'drg. Rina',
            'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T01:00:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z',
            'created_at' => '2036-11-10T00:00:00.000000Z', 'status' => 'pending_approval', 'status_label' => 'Menunggu Persetujuan',
        ])->hasFlash('booking.session.remaining_capacity', 2)->hasFlash('booking.session.queue_version', 1)
        ->where('sessions.0.remaining_capacity', 2)->where('activeAppointments.0.patient_id', $patient->id));
    expect(array_keys($page->viewData('page')['flash']['booking']))->toBe(['appointment', 'session']);
    expect(array_keys($page->viewData('page')['flash']['booking']['session']))->toBe([
        'id', 'doctor_id', 'doctor_name', 'branch_id', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at',
        'capacity', 'remaining_capacity', 'is_full', 'state', 'state_label', 'is_running', 'is_finished', 'can_book', 'queue_version',
    ]);
    Notification::assertNothingSent();
    $this->get($target)->assertInertia(fn (Assert $page) => $page->missingFlash('booking'));
})->with(['diri sendiri' => false, 'anggota keluarga' => true]);

it('D-113/117: FormRequest menolak input kosong bentuk salah dan ID hilang dengan pesan standar sebelum Action', function () {
    $this->actingAs($this->owner);
    foreach (['patient_id' => 'Pasien', 'appointment_session_id' => 'Sesi'] as $field => $label) {
        foreach ([[null, $label.' wajib diisi.'], ['salah', $label.' harus berupa bilangan bulat.'], [999999999, $label.' yang dipilih tidak valid.']] as [$value, $message]) {
            $payload = ['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id];
            $payload[$field] = $value;
            $this->postJson('/appointments', $payload)->assertUnprocessable()->assertJsonValidationErrors([$field => $message])
                ->assertInertiaFlashMissing('booking')->assertInertiaFlashMissing('toast');
        }
    }
    $this->assertDatabaseCount('appointments', 0);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->refresh()->queue_version)->toBe(0);
});

it('BOOK-11, D-116/117: HTTP mempertahankan pesan 422 bisnis dan tidak mengonfirmasi kegagalan', function (string $problem, string $field, string $message) {
    if ($problem === 'closed') {
        $this->session->update(['state' => SessionState::Closed]);
    } elseif ($problem === 'finished') {
        $this->session->update(['starts_at' => now()->subHour(), 'ends_at' => now()]);
    } elseif ($problem === 'horizon') {
        $this->session->update(['starts_at' => '2037-11-11 01:00:00', 'ends_at' => '2037-11-11 02:00:00']);
    } elseif ($problem === 'duplicate') {
        $this->patient->update(['name' => 'Siti Aminah']);
        Appointment::factory()->create(['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id]);
    } else {
        $this->session->update(['capacity' => 1]);
        Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    }
    $count = Appointment::query()->count();
    $payload = ['patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id];
    $this->actingAs($this->owner)->postJson('/appointments', $payload)->assertUnprocessable()
        ->assertExactJson(['message' => $message, 'errors' => [$field => [$message]]])
        ->assertInertiaFlashMissing('booking')->assertInertiaFlashMissing('toast');
    $this->from('/booking')->post('/appointments', $payload)->assertRedirect('/booking')
        ->assertSessionHasErrors([$field => $message])->assertInertiaFlashMissing('booking')->assertInertiaFlashMissing('toast');
    $this->assertDatabaseCount('appointments', $count);
    $this->assertDatabaseCount('appointment_events', 0);
    expect($this->session->refresh()->queue_version)->toBe(0);
})->with([
    ['closed', 'appointment_session_id', 'Sesi ini sudah ditutup'],
    ['finished', 'appointment_session_id', 'Sesi ini sudah ditutup'],
    ['horizon', 'appointment_session_id', 'Pendaftaran paling jauh 12 bulan ke depan. Silakan pilih sesi lain.'],
    ['duplicate', 'patient_id', 'Siti Aminah sudah terdaftar di sesi ini (Menunggu Persetujuan)'],
    ['full', 'appointment_session_id', 'Kuota sesi ini sudah penuh. Silakan pilih sesi lain.'],
]);
