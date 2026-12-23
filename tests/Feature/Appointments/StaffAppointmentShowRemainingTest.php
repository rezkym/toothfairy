<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

// PK-38, D-536, D-561, D-696, D-697: halaman detail pendaftaran petugas untuk pasien yang tersisa setelah sesi lewat: Batalkan tidak
// ditawarkan, Pindah jadwal juga untuk Menunggu, dan Tandai Tidak Hadir muncul (hanya untuk kelompok ini).
// Kontrak: project_doc/domains/04-booking/spec.md §4.6 butir 4, §4.7 butir 3; ui.md §2.4.
const SHOW_NO_SHOW_NOTICE = 'Sesi ini sudah lewat, jadi pasien tidak dapat dipulihkan ke antrean setelah ditandai tidak hadir.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC')); // Senin 08.00 WIB
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->passed = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-09 01:00:00', 'ends_at' => '2036-11-09 02:00:00',
    ]);
    $this->today = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 02:00:00', 'ends_at' => '2036-11-10 03:00:00',
    ]);
    $this->show = fn (string $status, ?AppointmentSession $session = null, ?User $user = null) => $this->actingAs($user ?? $this->registrar)
        ->get(route('staff.appointments.show', Appointment::factory()->registered()->for($session ?? $this->passed, 'session')->create(['status' => $status])))
        ->assertOk();
});

it('PK-38, D-696, D-697: pasien tersisa setelah sesi lewat tanpa Batalkan; Pindah jadwal dan Tandai Tidak Hadir tersedia', function (string $status) {
    ($this->show)($status)->assertInertia(fn (Assert $page) => $page->component('staff/appointments/show')
        ->where('appointment.can_cancel', false)->where('appointment.can_reschedule', true)
        ->where('appointment.can_mark_no_show', true)->where('appointment.no_show_notice', SHOW_NO_SHOW_NOTICE)->etc());
})->with(['registered', 'late', 'waiting']);

it('PK-38, D-266, D-696: dokter murni melihat Tandai Tidak Hadir tetapi tidak Pindah jadwal', function () {
    ($this->show)('waiting', null, $this->doctorUser)->assertInertia(fn (Assert $page) => $page
        ->where('appointment.can_cancel', false)->where('appointment.can_reschedule', false)->where('appointment.can_mark_no_show', true)->etc());
});

it('PK-38, D-696: pada hari sesi props lama tetap: Batalkan ada, Menunggu tanpa Pindah jadwal, tanpa kunci Tandai Tidak Hadir', function () {
    ($this->show)('waiting', $this->today)->assertInertia(fn (Assert $page) => $page
        ->where('appointment.can_cancel', true)->where('appointment.can_reschedule', false)
        ->missing('appointment.can_mark_no_show')->missing('appointment.no_show_notice')->etc());
});

it('PK-38, D-696: menunggu persetujuan pada sesi lewat bukan pasien tersisa: tetap dapat dibatalkan, tanpa Tandai Tidak Hadir', function () {
    ($this->show)('pending_approval')->assertInertia(fn (Assert $page) => $page
        ->where('appointment.can_cancel', true)->missing('appointment.can_mark_no_show')->etc());
});

it('PK-38, D-696: Tandai Tidak Hadir dari halaman detail memakai rute antrean yang sama dan diterima setelah sesi lewat', function () {
    $appointment = Appointment::factory()->registered()->for($this->passed, 'session')->create(['status' => 'waiting']);

    $this->actingAs($this->registrar)->post(route('staff.appointments.no-show', $appointment), ['whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::NoShow);
});
