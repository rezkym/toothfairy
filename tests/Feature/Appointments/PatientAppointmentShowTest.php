<?php

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-138, MT-T4.9-02 bagian A (BOOK-06, TC-36, DL-32): data halaman detail pendaftaran pasien.
 * Halaman `patient/appointments/show` ada sejak bagian B (D-139), jadi tanpa `withoutVite()`/`component(..., false)`.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->self = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    $this->doctor = Doctor::factory()->create(['display_name' => 'drg. Rina']);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 08:00:00', 'ends_at' => '2036-11-10 09:00:00',
    ]);
});

function showBooking(object $test, string $state = 'pendingApproval', ?Patient $patient = null, array $attributes = []): Appointment
{
    $patient ??= $test->self;

    return Appointment::factory()->{$state}()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $test->session->id,
        'created_by_user_id' => $test->owner->id, ...$attributes,
    ]);
}

function showPage(object $test, Appointment $appointment, ?User $user = null)
{
    return $test->actingAs($user ?? $test->owner)->get(route('patient.appointments.show', $appointment));
}

it('D-138: route GET /appointments/{appointment} bernama patient.appointments.show', function () {
    expect(route('patient.appointments.show', 5, false))->toBe('/appointments/5');
});

it('D-138: pemilik akun membuka detail pasien sendiri dan anggota keluarga dengan props whitelist', function () {
    $child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Pertama', 'nik' => '3201010101010001']);
    foreach ([$this->self, $child] as $patient) {
        $appointment = showBooking($this, 'pendingApproval', $patient);
        showPage($this, $appointment)->assertOk()->assertInertia(fn (Assert $page) => $page->component('patient/appointments/show')
            ->where('appointment.id', $appointment->id)
            ->where('appointment.reference_number', $appointment->reference_number)
            ->where('appointment.patient_name', $patient->name)
            ->where('appointment.doctor_name', 'drg. Rina')
            ->where('appointment.branch_name', 'Cabang Utama')
            ->where('appointment.branch_timezone', 'Asia/Jakarta')
            ->where('appointment.starts_at', '2036-11-10T08:00:00.000000Z')
            ->where('appointment.ends_at', '2036-11-10T09:00:00.000000Z')
            ->where('appointment.status', 'pending_approval')
            ->where('appointment.status_label', AppointmentStatus::PendingApproval->label())
            ->where('bookingRules.self_cancellation_cutoff_minutes', config('clinic.self_cancellation_cutoff_minutes'))
            ->etc());
    }
});

it('D-138, DL-32: props appointment dan events hanya berisi field whitelist tanpa HP, NIK, klinis, atau aktor internal', function () {
    $this->self->update(['nik' => '3201010101010009', 'phone' => '6281234567890']);
    $appointment = showBooking($this);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'actor_user_id' => $this->owner->id, 'from_sort_order' => 1, 'to_sort_order' => 2]);
    showPage($this, $appointment)->assertInertia(fn (Assert $page) => $page
        ->has('appointment', fn (Assert $a) => $a->hasAll([
            'id', 'reference_number', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at',
            'status', 'status_label', 'queue_number', 'rejection_reason', 'cancellation_reason',
            'can_cancel', 'can_reschedule', 'cancellation_cutoff_passed', 'has_pending_reschedule',
        ]))
        ->has('events.0', fn (Assert $e) => $e->hasAll(['id', 'to_status', 'to_status_label', 'reason', 'occurred_at']))
        ->where('bookingRules', ['self_cancellation_cutoff_minutes' => (int) config('clinic.self_cancellation_cutoff_minutes')])
        ->has('events', 1)
        ->missing('appointment.patient_id'));
    $body = showPage($this, $appointment)->getContent();
    expect($body)->not->toContain($this->self->nik)->not->toContain((string) $this->self->phone);
});

it('D-138: nomor antrean null saat menunggu persetujuan dan terisi setelah terdaftar', function () {
    $pending = showBooking($this);
    showPage($this, $pending)->assertInertia(fn (Assert $page) => $page->where('appointment.queue_number', null)->etc());
    $pending->delete();
    $registered = showBooking($this, 'registered', attributes: ['queue_number' => 7, 'sort_order' => 7]);
    showPage($this, $registered)->assertInertia(fn (Assert $page) => $page->where('appointment.queue_number', 7)
        ->where('appointment.status', 'registered')->etc());
});

it('D-138, BOOK-06: alasan penolakan dan pembatalan terkirim', function () {
    $rejected = showBooking($this, attributes: ['status' => AppointmentStatus::Rejected, 'rejection_reason' => 'Dokter berhalangan']);
    showPage($this, $rejected)->assertInertia(fn (Assert $page) => $page->where('appointment.rejection_reason', 'Dokter berhalangan')
        ->where('appointment.cancellation_reason', null)->etc());
    $cancelled = showBooking($this, 'registered', attributes: ['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'Klinik tutup', 'cancelled_at' => now()]);
    showPage($this, $cancelled)->assertInertia(fn (Assert $page) => $page->where('appointment.cancellation_reason', 'Klinik tutup')->etc());
});

it('D-138, BOOK-06: riwayat status dari appointment_events urut waktu lalu id, tanpa event reordered', function () {
    $appointment = showBooking($this);
    $second = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'from_status' => AppointmentStatus::PendingApproval,
        'to_status' => AppointmentStatus::Registered, 'occurred_at' => '2036-11-09 10:00:00', 'reason' => null]);
    $first = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'to_status' => AppointmentStatus::PendingApproval, 'occurred_at' => '2036-11-09 09:00:00']);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'event_type' => AppointmentEventType::Reordered, 'to_status' => null, 'from_sort_order' => 1, 'to_sort_order' => 2, 'occurred_at' => '2036-11-09 11:00:00']);
    $tie = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'to_status' => AppointmentStatus::Cancelled, 'reason' => 'Berubah rencana', 'occurred_at' => '2036-11-09 10:00:00']);
    AppointmentEvent::factory()->create(['occurred_at' => '2036-11-09 08:00:00']);

    showPage($this, $appointment)->assertInertia(fn (Assert $page) => $page->has('events', 3)
        ->where('events.0.id', $first->id)->where('events.0.to_status', 'pending_approval')
        ->where('events.0.to_status_label', AppointmentStatus::PendingApproval->label())
        ->where('events.0.occurred_at', '2036-11-09T09:00:00.000000Z')
        ->where('events.1.id', $second->id)->where('events.2.id', $tie->id)
        ->where('events.2.reason', 'Berubah rencana')->etc());
});

it('D-138: aksi tombol mengikuti aturan Action: pending bisa ditarik, registered sebelum/tepat/lewat cutoff', function () {
    $pending = showBooking($this);
    showPage($this, $pending)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', true)
        ->where('appointment.can_reschedule', false)->where('appointment.cancellation_cutoff_passed', false)
        ->where('appointment.has_pending_reschedule', false)->etc());
    $pending->delete();

    $registered = showBooking($this, 'registered');
    $cutoff = (int) config('clinic.self_cancellation_cutoff_minutes');
    foreach ([[-120, true], [0, true], [1, false]] as [$minutesBefore, $allowed]) {
        $this->travelTo(CarbonImmutable::parse('2036-11-10 08:00:00', 'UTC')->subMinutes($cutoff)->addMinutes($minutesBefore));
        showPage($this, $registered)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', $allowed)
            ->where('appointment.can_reschedule', $allowed)->where('appointment.cancellation_cutoff_passed', ! $allowed)->etc());
    }
});

it('D-138: pending_approval yang sesinya sudah selesai tidak bisa ditarik', function () {
    $pending = showBooking($this);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 09:00:01', 'UTC'));
    showPage($this, $pending)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', false)
        ->where('appointment.cancellation_cutoff_passed', false)->etc());
});

it('D-138: status lain tidak punya aksi mandiri', function (AppointmentStatus $status) {
    $appointment = showBooking($this, 'registered', attributes: ['status' => $status]);
    showPage($this, $appointment)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', false)
        ->where('appointment.can_reschedule', false)->where('appointment.cancellation_cutoff_passed', false)
        ->where('appointment.has_pending_reschedule', false)->etc());
})->with([AppointmentStatus::Waiting, AppointmentStatus::Late, AppointmentStatus::InService, AppointmentStatus::Completed,
    AppointmentStatus::NoShow, AppointmentStatus::Cancelled, AppointmentStatus::Rejected]);

it('D-138 butir 4: pengganti ubah jadwal PendingApproval membuat can_reschedule false dan has_pending_reschedule true; ditolak membukanya lagi', function () {
    $original = showBooking($this, 'registered');
    $replacement = showBooking($this, attributes: ['rescheduled_from_appointment_id' => $original->id]);
    showPage($this, $original)->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', true)
        ->where('appointment.can_reschedule', false)->where('appointment.can_cancel', true)->etc());
    $replacement->update(['status' => AppointmentStatus::Rejected]);
    showPage($this, $original)->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', false)
        ->where('appointment.can_reschedule', true)->etc());
});

it('D-138, TC-36: akun lain, pasien offline, dan ID hilang memberi 404', function () {
    $other = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $appointment = showBooking($this);
    showPage($this, $appointment, $other)->assertNotFound();
    $offline = Appointment::factory()->for(Patient::factory()->state(['account_user_id' => null]))->create();
    showPage($this, $offline)->assertNotFound();
    $this->actingAs($this->owner)->get(route('patient.appointments.show', $appointment->id + 1000))->assertNotFound();
});

it('D-138: pengguna login tanpa role patient atau tanpa izin book-own mendapat 403', function () {
    $appointment = showBooking($this);
    foreach ([User::factory()->withCurrentConsent()->create(), User::factory()->doctor()->withCurrentConsent()->create(),
        User::factory()->withCurrentConsent()->create()->assignRole('admin')] as $user) {
        showPage($this, $appointment, $user)->assertForbidden();
    }
    Role::findByName('patient')->revokePermissionTo('appointments.book-own');
    $this->owner = $this->owner->fresh();
    showPage($this, $appointment)->assertForbidden();
});

it('D-138: tamu masuk dulu, password sementara dan persetujuan terkini mengunci halaman', function () {
    $appointment = showBooking($this);
    $this->get(route('patient.appointments.show', $appointment))->assertRedirect(route('login'));
    $this->owner->update(['must_change_password' => true]);
    showPage($this, $appointment)->assertRedirect(route('temporary-password.edit'));
    $noConsent = User::factory()->patientWithSelfProfile()->create();
    $own = Appointment::factory()->for(Patient::query()->where('account_user_id', $noConsent->id)->sole())->create();
    showPage($this, $own, $noConsent)->assertRedirect(route('consent.edit'));
});
