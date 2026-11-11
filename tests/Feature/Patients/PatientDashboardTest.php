<?php

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Patient\DashboardController as PatientDashboardController;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-136, MT-T4.9-01 bagian A (BOOK-06, BOOK-19, QUEUE-11, D-36): data Beranda pasien. Halaman belum ada → withoutVite().
 * `/dashboard` belum diubah (entry pasien = bagian B, preseden D-123), jadi controller diuji lewat route khusus test.
 */
beforeEach(function () {
    $this->withoutVite();
    Route::middleware(['web', 'auth'])->get('/__test/patient-dashboard', [PatientDashboardController::class, 'index']);
    $this->travelTo(CarbonImmutable::parse('2026-11-10 01:00:00', 'UTC'));
    $this->owner = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create(['name' => 'Budi Pemilik']);
    $this->self = Patient::query()->where('account_user_id', $this->owner->id)->sole();
});

function dashboardBooking(Patient $patient, AppointmentStatus $status, string $startsAt = '2026-11-12 02:00:00', ?AppointmentSession $session = null): Appointment
{
    $session ??= AppointmentSession::factory()->create(['starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addMinutes(30)]);

    return Appointment::factory()->create([
        'created_by_user_id' => $patient->account_user_id, 'patient_id' => $patient->id,
        'appointment_session_id' => $session->id, 'status' => $status,
    ]);
}

it('D-136: pasien membuka Beranda dan menerima patient/dashboard dengan satu prop upcomingAppointments', function () {
    $this->actingAs($this->owner)->get('/__test/patient-dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/dashboard', false)
            ->where('upcomingAppointments', [])->etc());
});

it('D-36, BOOK-19: semua pendaftaran mendatang seluruh anggota keluarga terkirim, tanpa batas 5, urut tanggal lalu id', function () {
    $child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Pertama']);
    $late = dashboardBooking($this->self, AppointmentStatus::Registered, '2026-11-20 02:00:00');
    $sameDayFirst = dashboardBooking($child, AppointmentStatus::PendingApproval, '2026-11-12 02:00:00');
    $sameSession = $sameDayFirst->session;
    $sameDaySecond = dashboardBooking($this->self, AppointmentStatus::Registered, session: $sameSession);
    $extra = collect(range(1, 5))->map(fn (int $i) => dashboardBooking($this->self, AppointmentStatus::Registered, '2026-11-2'.$i.' 03:00:00'));

    $this->actingAs($this->owner)->get('/__test/patient-dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingAppointments', 8)
            ->where('upcomingAppointments.0.id', $sameDayFirst->id)
            ->where('upcomingAppointments.1.id', $sameDaySecond->id)
            ->where('upcomingAppointments.2.id', $late->id)
            ->where('upcomingAppointments.7.id', $extra->last()->id)->etc());
});

it('D-136, design/06: tiap baris menyebut nama pasien dan memakai field whitelist tanpa identitas lain', function () {
    $child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Pertama']);
    $booking = dashboardBooking($child, AppointmentStatus::PendingApproval);
    $session = $booking->session->load(['doctor', 'branch']);

    $this->actingAs($this->owner)->get('/__test/patient-dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('upcomingAppointments.0', [
            'id' => $booking->id, 'reference_number' => $booking->reference_number, 'patient_name' => 'Anak Pertama',
            'doctor_name' => $session->doctor->display_name, 'branch_name' => $session->branch->name,
            'branch_timezone' => $session->branch->timezone,
            'starts_at' => $session->starts_at->toISOString(), 'ends_at' => $session->ends_at->toISOString(),
            'status' => 'pending_approval', 'status_label' => AppointmentStatus::PendingApproval->label(),
        ])->etc());
});

it('QUEUE-11, D-136: hanya status aktif yang tampil; batal, ditolak, selesai, tidak hadir tidak', function (AppointmentStatus $status, bool $shown) {
    dashboardBooking($this->self, $status);

    $this->actingAs($this->owner)->get('/__test/patient-dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingAppointments', $shown ? 1 : 0)->etc());
})->with([
    [AppointmentStatus::PendingApproval, true], [AppointmentStatus::Registered, true], [AppointmentStatus::Waiting, true],
    [AppointmentStatus::Late, true], [AppointmentStatus::InService, true],
    [AppointmentStatus::Cancelled, false], [AppointmentStatus::Rejected, false],
    [AppointmentStatus::Completed, false], [AppointmentStatus::NoShow, false],
]);

it('D-136: sesi yang sedang berjalan tampil, sesi yang sudah selesai tidak', function () {
    dashboardBooking($this->self, AppointmentStatus::Waiting, session: AppointmentSession::factory()->running()->create());
    dashboardBooking($this->self, AppointmentStatus::Waiting, session: AppointmentSession::factory()->finished()->create());

    $this->actingAs($this->owner)->get('/__test/patient-dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingAppointments', 1)->etc());
});

it('PRD §11.5, 07-security §5: booking pasien akun lain tidak ikut terkirim', function () {
    $other = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();
    $otherPatient = Patient::query()->where('account_user_id', $other->id)->sole();
    dashboardBooking($otherPatient, AppointmentStatus::Registered);
    $mine = dashboardBooking($this->self, AppointmentStatus::Registered);

    $this->actingAs($this->owner)->get('/__test/patient-dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('upcomingAppointments', 1)
            ->where('upcomingAppointments.0.id', $mine->id)->etc());
});

it('D-136: tamu dialihkan ke login; gerbang password sementara dan persetujuan tetap berlaku', function () {
    $this->get('/__test/patient-dashboard')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->patientWithSelfProfile()->create())->get('/__test/patient-dashboard')->assertRedirect('/consent');
    $this->actingAs(User::factory()->withCurrentConsent()->temporaryAccount()->patientWithSelfProfile()->create())
        ->get('/__test/patient-dashboard')->assertRedirect('/password/change-temporary');
});
