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

// PK-38, D-697: halaman ubah jadwal petugas (`staff.walk-in.create?reschedule_appointment_id=`) dibuka pada tanggal hari ini menurut zona
// cabang sesi bila tanggal sesi asal sudah lewat; selain itu tetap tanggal sesi asal, dan `date` yang dikirim pengguna dihormati. Jalur pasien
// (`patient.booking.create`) tidak berubah. Dokumen: project_doc/domains/04-booking/spec.md §4.7 butir 3 dan ui.md §3.3.
// Sesi asal Senin, 10 November 2036 09.00–10.00 waktu cabang; jam dibekukan di sekitar pergantian hari zona.
beforeEach(function () {
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->scenario = function (string $zone, string $originLocalDate = '2036-11-10'): void {
        $this->zone = $zone;
        $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => $zone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
        $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
        $this->session = fn (string $localDate): AppointmentSession => AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
            'starts_at' => CarbonImmutable::parse($localDate.' 09:00:00', $zone)->utc(), 'ends_at' => CarbonImmutable::parse($localDate.' 10:00:00', $zone)->utc(),
        ]);
        $this->origin = ($this->session)($originLocalDate);
    };
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, $this->zone)->utc());
    $this->appointmentOn = fn (AppointmentSession $session, string $status): Appointment => Appointment::factory()->registered()
        ->for($session, 'session')->create(['status' => $status, 'queue_number' => 1, 'sort_order' => 1]);
    $this->openPage = fn (Appointment $appointment, array $query = []) => $this->actingAs($this->registrar)
        ->get(route('staff.walk-in.create', ['reschedule_appointment_id' => $appointment->id, ...$query]));
});

it('PK-38, D-697: sesi asal kemarin: halaman petugas terbuka pada tanggal hari ini menurut zona cabang, lalu pindah ke sesi hari ini berhasil', function (string $zone, string $status) {
    ($this->scenario)($zone);
    $today = ($this->session)('2036-11-12');
    $appointment = ($this->appointmentOn)($this->origin, $status);
    ($this->at)('2036-11-12 00:00:00'); // tepat pergantian hari lokal; sesi 10 November sudah lewat

    ($this->openPage)($appointment)->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/walk-in/create')
        ->where('filters.date', '2036-11-12')->where('filters.doctor_id', $this->doctor->id)->where('filters.branch_id', $this->branch->id)
        ->where('rescheduleAppointment.id', $appointment->id)->has('sessions', 1)->where('sessions.0.id', $today->id)->etc());

    $this->actingAs($this->registrar)->postJson(route('staff.appointments.reschedule', $appointment), ['whatsapp_send' => false, 'appointment_session_id' => $today->id, 'reason' => 'Sesi sudah lewat'])->assertCreated();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
})->with(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])->with(['registered', 'late', 'waiting']);

it('PK-38, D-697: satu detik sebelum pergantian hari lokal tanggal awal tetap hari itu, dan sesi asal yang berakhir hari ini tetap tanggal asalnya', function () {
    ($this->scenario)('Asia/Jayapura');
    $appointment = ($this->appointmentOn)($this->origin, 'registered');
    ($this->at)('2036-11-10 23:59:59'); // Senin 23.59.59 WIT; sesi 09.00–10.00 sudah selesai tetapi hari sesi belum berakhir

    ($this->openPage)($appointment)->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.date', '2036-11-10')->etc());
});

it('PK-38, D-697: sesi asal besok tetap tanggal besok', function () {
    ($this->scenario)('Asia/Makassar', '2036-11-13');
    $appointment = ($this->appointmentOn)($this->origin, 'registered');
    ($this->at)('2036-11-12 00:00:00');

    ($this->openPage)($appointment)->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.date', '2036-11-13')->etc());
});

it('PK-38, D-697: date yang dikirim pengguna tetap dihormati', function () {
    ($this->scenario)('Asia/Jakarta');
    ($this->session)('2036-11-14');
    $appointment = ($this->appointmentOn)($this->origin, 'registered');
    ($this->at)('2036-11-12 08:00:00');

    ($this->openPage)($appointment, ['date' => '2036-11-14'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.date', '2036-11-14')->etc());
});

it('PK-38, D-697: jalur pasien tidak berubah: sesi asal yang sudah lewat tetap ditolak halaman ubah jadwal pasien dengan galat tanggal', function () {
    ($this->scenario)('Asia/Jakarta');
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $appointment = ($this->appointmentOn)($this->origin, 'registered');
    $appointment->update(['patient_id' => Patient::query()->where('account_user_id', $owner->id)->sole()->id]);
    ($this->at)('2036-11-12 08:00:00');

    $this->actingAs($owner)->get(route('patient.booking.create', ['reschedule_appointment_id' => $appointment->id]))
        ->assertRedirect()->assertSessionHasErrors('date');
});
