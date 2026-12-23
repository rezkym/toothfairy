<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-266 (23 Nov 2026), D-268: dokter tidak mendaftarkan walk-in dan tidak mengubah jadwal janji pasien; asisten dokter,
 * Admin cabang, dan Superadmin tidak berubah. Izin `appointments.manage`/`patients.manage` dokter tidak dicabut: yang
 * ditambah gerbang peran. `walk-in/accounts` dipakai bersama dialog "Pindahkan/Tautkan akun" di halaman Pasien (izin
 * `patients.move-account` dokter) sehingga tetap terbuka bagi dokter.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-11 01:00:00', 'ends_at' => '2036-11-11 02:00:00',
    ]);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah']);
    $this->booking = Appointment::factory()->registered()->create([
        'patient_id' => $this->patient->id, 'appointment_session_id' => $this->session->id, 'queue_number' => 1, 'sort_order' => 1,
    ]);
});

/** Aktor menurut jenisnya; semuanya sudah lolos gerbang consent/onboarding. */
function roleGateActor(object $test, string $kind): User
{
    return match ($kind) {
        'dokter' => $test->doctorUser,
        'dokter + asisten' => tap($test->doctorUser, fn (User $user) => $user->assignRole('assistant')),
        'asisten' => User::factory()->assistantOf($test->doctor, $test->branch)->withCurrentConsent()->create(),
        'admin cabang' => User::factory()->withCurrentConsent()->adminOf($test->branch)->create(),
        'admin tanpa cabang' => User::factory()->withCurrentConsent()->create()->assignRole('admin'),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
    };
}

/** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
function roleGateRequests(object $test): array
{
    return [
        'halaman walk-in' => ['GET', route('staff.walk-in.create', absolute: false), []],
        'halaman ubah jadwal' => ['GET', route('staff.walk-in.create', ['reschedule_appointment_id' => $test->booking->id], false), []],
        'cari pasien' => ['GET', route('staff.walk-in.patients', ['q' => 'Siti'], false), []],
        'simpan walk-in' => ['POST', route('staff.walk-in.store', absolute: false), [
            'patient_mode' => 'existing', 'patient_id' => $test->patient->id,
            'appointment_session_id' => $test->target->id, 'identity_verified' => true,
        ]],
        'simpan ubah jadwal' => ['POST', route('staff.appointments.reschedule', $test->booking, false), ['appointment_session_id' => $test->target->id, 'reason' => 'Alasan uji', 'whatsapp_send' => false]],
    ];
}

it('D-266: dokter ditolak 403 pada halaman, pencarian pasien, simpan walk-in, dan ubah jadwal staf tanpa mengubah data', function (string $name) {
    $before = Appointment::query()->count();
    [$method, $url, $payload] = roleGateRequests($this)[$name];

    $this->actingAs(roleGateActor($this, 'dokter'))->call($method, $url, $payload, server: ['HTTP_ACCEPT' => 'application/json'])->assertForbidden();

    expect(Appointment::query()->count())->toBe($before)->and($this->booking->refresh()->status)->toBe(AppointmentStatus::Registered);
})->with(['halaman walk-in', 'halaman ubah jadwal', 'cari pasien', 'simpan walk-in', 'simpan ubah jadwal']);

it('D-266: asisten, Admin cabang, dan Superadmin tetap boleh pada semua jalur walk-in dan ubah jadwal', function (string $kind, string $name) {
    [$method, $url, $payload] = roleGateRequests($this)[$name];

    $response = $this->actingAs(roleGateActor($this, $kind))->call($method, $url, $payload, server: ['HTTP_ACCEPT' => 'application/json']);

    expect($response->status())->toBeIn([200, 201]);
})->with(['asisten', 'admin cabang', 'superadmin'])->with(['halaman walk-in', 'halaman ubah jadwal', 'cari pasien', 'simpan walk-in', 'simpan ubah jadwal']);

it('D-266: akun dokter yang juga asisten tetap menjalankan tugas asisten', function () {
    $this->actingAs(roleGateActor($this, 'dokter + asisten'))->get(route('staff.walk-in.create'))->assertOk();
});

it('D-266: Admin tanpa cabang tetap ditolak pada semua jalur (Gate::before)', function (string $name) {
    [$method, $url, $payload] = roleGateRequests($this)[$name];

    $this->actingAs(roleGateActor($this, 'admin tanpa cabang'))->call($method, $url, $payload, server: ['HTTP_ACCEPT' => 'application/json'])->assertForbidden();
})->with(['halaman walk-in', 'halaman ubah jadwal', 'cari pasien', 'simpan walk-in', 'simpan ubah jadwal']);

it('D-268: dokter tetap memakai walk-in/accounts untuk dialog Pindahkan dan Tautkan akun di halaman Pasien', function () {
    $owner = User::factory()->create(['name' => 'Keluarga Unik', 'phone' => '6281112345678'])->assignRole('patient');

    $this->actingAs(roleGateActor($this, 'dokter'))->getJson(route('staff.walk-in.accounts', ['q' => 'Keluarga']))->assertOk()
        ->assertExactJson(['data' => [['id' => $owner->id, 'name' => 'Keluarga Unik', 'phone' => '6281112345678']]]);
});

it('D-266: auth.user.can_walk_in salah untuk dokter dan Admin tanpa cabang, benar untuk asisten, Admin cabang, dan Superadmin', function (string $kind, bool $expected) {
    $this->actingAs(roleGateActor($this, $kind))->get(route('profile.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can_walk_in', $expected));
})->with([['dokter', false], ['admin tanpa cabang', false], ['asisten', true], ['admin cabang', true], ['superadmin', true], ['dokter + asisten', true]]);

it('D-266: can_walk_in salah untuk pasien', function () {
    $this->actingAs(User::factory()->patientWithSelfProfile()->withCurrentConsent()->create())->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can_walk_in', false));
});

it('D-266: can_reschedule detail janji salah untuk dokter dan benar untuk asisten, Admin cabang, dan Superadmin pada janji yang boleh dipindah', function (string $kind, bool $expected) {
    $this->actingAs(roleGateActor($this, $kind))->get(route('staff.appointments.show', $this->booking))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.can_reschedule', $expected)->where('appointment.can_cancel', true)->etc());
})->with([['dokter', false], ['asisten', true], ['admin cabang', true], ['superadmin', true]]);
