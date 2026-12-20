<?php

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/**
 * D-141, MT-T4.6-03 bagian A (BOOK-10, TC-36, DL-32): data halaman detail pendaftaran petugas.
 * Halaman `staff/appointments/show` ada sejak bagian B (MT-T4.6-03): `withoutVite()` dan `component(..., false)` dilepas.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-10 08:00:00', 'ends_at' => '2036-11-10 09:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'capacity' => 5,
        'starts_at' => '2036-11-11 08:00:00', 'ends_at' => '2036-11-11 09:00:00',
    ]);
    // D-266: `can_reschedule` benar untuk pengubah jadwal (asisten), salah untuk dokter.
    $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
});

function staffShowBooking(object $test, string $state = 'pendingApproval', array $attributes = []): Appointment
{
    return Appointment::factory()->{$state}()->create(['appointment_session_id' => $test->session->id, ...$attributes]);
}

function staffShowPage(object $test, Appointment $appointment, ?User $user = null)
{
    return $test->actingAs($user ?? $test->staff)->get(route('staff.appointments.show', $appointment));
}

it('D-141: route GET /staff/appointments/{appointment} bernama staff.appointments.show', function () {
    expect(route('staff.appointments.show', 5, false))->toBe('/staff/appointments/5');
});

it('D-141, BOOK-10: petugas dalam scope membuka detail dengan props lengkap', function () {
    $patient = Patient::factory()->create(['name' => 'Nadia Putri']);
    $appointment = staffShowBooking($this, 'registered', ['patient_id' => $patient->id, 'queue_number' => 7, 'sort_order' => 7]);
    staffShowPage($this, $appointment, $this->registrar)->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/appointments/show')
        ->where('appointment', [
            'id' => $appointment->id, 'reference_number' => $appointment->reference_number,
            'source' => 'offline', 'source_label' => AppointmentSource::Offline->label(),
            'status' => 'registered', 'status_label' => AppointmentStatus::Registered->label(),
            'queue_number' => 7, 'rejection_reason' => null, 'cancellation_reason' => null,
            'patient_name' => 'Nadia Putri', 'medical_record_number' => $patient->medical_record_number,
            'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T08:00:00.000000Z', 'ends_at' => '2036-11-10T09:00:00.000000Z',
            'can_cancel' => true, 'can_reschedule' => true, 'has_pending_reschedule' => false,
            'visit_url' => null, 'patient_url' => route('staff.patients.show', $patient, absolute: false),
        ])->has('events', 0)->etc());
});

it('D-141, DL-32: props appointment dan events hanya field whitelist tanpa HP, NIK, klinis, atau aktor', function () {
    $appointment = staffShowBooking($this);
    $appointment->patient->update(['nik' => '3201010101010009', 'phone' => '6281234567890']);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'actor_user_id' => $this->staff->id,
        'to_status' => AppointmentStatus::PendingApproval, 'reason' => 'Catatan']);
    staffShowPage($this, $appointment)->assertInertia(fn (Assert $page) => $page
        ->has('appointment', fn (Assert $a) => $a->hasAll([
            'id', 'reference_number', 'source', 'source_label', 'status', 'status_label', 'queue_number',
            'rejection_reason', 'cancellation_reason', 'patient_name', 'medical_record_number',
            'doctor_name', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at',
            'can_cancel', 'can_reschedule', 'has_pending_reschedule', 'visit_url', 'patient_url',
        ]))
        ->has('events.0', fn (Assert $e) => $e->hasAll(['id', 'to_status', 'to_status_label', 'reason', 'occurred_at']))
        ->has('events', 1)->missing('appointment.patient_id')->missing('events.0.actor_user_id')->missing('events.0.actor_name'));
    $body = staffShowPage($this, $appointment)->getContent();
    expect($body)->not->toContain('3201010101010009')->not->toContain('6281234567890');
});

it('D-141: nomor antrean null saat menunggu persetujuan dan sumber online', function () {
    staffShowPage($this, staffShowBooking($this))->assertInertia(fn (Assert $page) => $page
        ->where('appointment.queue_number', null)->where('appointment.source', 'online')->where('appointment.source_label', AppointmentSource::Online->label())->etc());
});

it('D-141, BOOK-10: alasan penolakan dan pembatalan terkirim', function () {
    $rejected = staffShowBooking($this, attributes: ['status' => AppointmentStatus::Rejected, 'rejection_reason' => 'Dokter berhalangan']);
    staffShowPage($this, $rejected)->assertInertia(fn (Assert $page) => $page->where('appointment.rejection_reason', 'Dokter berhalangan')
        ->where('appointment.cancellation_reason', null)->etc());
    $cancelled = staffShowBooking($this, 'registered', ['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => 'Klinik tutup', 'cancelled_at' => now()]);
    staffShowPage($this, $cancelled)->assertInertia(fn (Assert $page) => $page->where('appointment.cancellation_reason', 'Klinik tutup')
        ->where('appointment.rejection_reason', null)->etc());
});

it('D-141: riwayat status urut waktu lalu id, tanpa event reordered dan tanpa event pendaftaran lain', function () {
    $appointment = staffShowBooking($this);
    $second = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'from_status' => AppointmentStatus::PendingApproval,
        'to_status' => AppointmentStatus::Registered, 'occurred_at' => '2036-11-09 10:00:00', 'reason' => null]);
    $first = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'to_status' => AppointmentStatus::PendingApproval, 'occurred_at' => '2036-11-09 09:00:00']);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'event_type' => AppointmentEventType::Reordered, 'to_status' => null,
        'from_sort_order' => 1, 'to_sort_order' => 2, 'occurred_at' => '2036-11-09 11:00:00']);
    $tie = AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'to_status' => AppointmentStatus::Cancelled, 'reason' => 'Berubah rencana', 'occurred_at' => '2036-11-09 10:00:00']);
    AppointmentEvent::factory()->create(['occurred_at' => '2036-11-09 08:00:00']);

    staffShowPage($this, $appointment)->assertInertia(fn (Assert $page) => $page->has('events', 3)
        ->where('events.0.id', $first->id)->where('events.0.to_status', 'pending_approval')
        ->where('events.0.to_status_label', AppointmentStatus::PendingApproval->label())
        ->where('events.0.occurred_at', '2036-11-09T09:00:00.000000Z')
        ->where('events.1.id', $second->id)->where('events.2.id', $tie->id)
        ->where('events.2.reason', 'Berubah rencana')->etc());
});

it('D-141: semua status dapat dibuka petugas dalam scope', function (AppointmentStatus $status) {
    $appointment = staffShowBooking($this, 'registered', ['status' => $status]);
    staffShowPage($this, $appointment)->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/appointments/show')
        ->where('appointment.status', $status->value)->etc());
})->with(AppointmentStatus::cases());

it('D-141, D-130/131: can_cancel dan can_reschedule mengikuti hasil Action untuk setiap status', function (AppointmentStatus $status) {
    $appointment = staffShowBooking($this, 'registered', ['status' => $status]);
    $flags = [];
    staffShowPage($this, $appointment, $this->registrar)->assertInertia(function (Assert $page) use (&$flags): void {
        $props = $page->toArray()['props']['appointment'];
        $flags = [$props['can_cancel'], $props['can_reschedule']];
    });

    $cancel = $this->postJson(route('staff.appointments.cancel', $appointment), ['whatsapp_send' => false, 'cancellation_reason' => 'Uji aturan']);
    expect($cancel->status())->toBeIn([200, 201, 302, 422])->and($cancel->status() !== 422)->toBe($flags[0]);

    // Pendaftaran dikembalikan ke status awal agar reschedule diuji dari state yang sama.
    Appointment::query()->whereKey($appointment->id)->update(['status' => $status, 'cancelled_at' => null, 'cancelled_by_user_id' => null, 'cancellation_reason' => null]);
    $reschedule = $this->postJson(route('staff.appointments.reschedule', $appointment), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji']);
    expect($reschedule->status())->toBeIn([200, 201, 302, 422])->and($reschedule->status() !== 422)->toBe($flags[1]);
})->with(AppointmentStatus::cases());

it('D-141, D-130: tombol batal hanya pending, registered, waiting, late; ubah jadwal hanya registered dan late', function (AppointmentStatus $status, bool $cancel, bool $reschedule) {
    $appointment = staffShowBooking($this, 'registered', ['status' => $status]);
    staffShowPage($this, $appointment, $this->registrar)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', $cancel)
        ->where('appointment.can_reschedule', $reschedule)->where('appointment.has_pending_reschedule', false)->etc());
})->with([
    [AppointmentStatus::PendingApproval, true, false], [AppointmentStatus::Registered, true, true],
    [AppointmentStatus::Waiting, true, false], [AppointmentStatus::Late, true, true],
    [AppointmentStatus::NoShow, false, false], [AppointmentStatus::InService, false, false],
    [AppointmentStatus::Completed, false, false], [AppointmentStatus::Rejected, false, false], [AppointmentStatus::Cancelled, false, false],
]);

it('D-141, D-130: petugas tidak terikat cutoff atau waktu sesi', function () {
    $appointment = staffShowBooking($this, 'registered');
    foreach (['2036-11-10 07:59:00', '2036-11-10 08:30:00', '2036-11-10 09:30:00'] as $moment) {
        $this->travelTo(CarbonImmutable::parse($moment, 'UTC'));
        staffShowPage($this, $appointment, $this->registrar)->assertInertia(fn (Assert $page) => $page->where('appointment.can_cancel', true)
            ->where('appointment.can_reschedule', true)->etc());
    }
});

it('D-141, D-131: pengganti ubah jadwal pending membuat can_reschedule false dan has_pending_reschedule true; ditolak membukanya lagi', function () {
    $original = staffShowBooking($this, 'registered');
    $replacement = staffShowBooking($this, attributes: ['rescheduled_from_appointment_id' => $original->id, 'appointment_session_id' => $this->target->id]);
    staffShowPage($this, $original, $this->registrar)->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', true)
        ->where('appointment.can_reschedule', false)->where('appointment.can_cancel', true)->etc());
    $this->postJson(route('staff.appointments.reschedule', $original), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, 'reason' => 'Alasan uji'])->assertStatus(422);

    $replacement->update(['status' => AppointmentStatus::Rejected]);
    staffShowPage($this, $original, $this->registrar)->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', false)
        ->where('appointment.can_reschedule', true)->etc());
});

it('D-141, D-120: asisten pasangan tepat membuka, pasangan lain 404 (pencabutan: gerbang onboarding D-92)', function () {
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    $otherSession = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id,
        'starts_at' => '2036-11-12 08:00:00', 'ends_at' => '2036-11-12 09:00:00']);
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $own = staffShowBooking($this);
    $other = Appointment::factory()->create(['appointment_session_id' => $otherSession->id]);
    staffShowPage($this, $own, $assistant)->assertOk();
    staffShowPage($this, $other, $assistant)->assertNotFound();

});

it('TC-36, D-141: di luar scope, dokter lain, dan ID hilang memberi 404', function () {
    $foreign = Appointment::factory()->create(['appointment_session_id' => AppointmentSession::factory()->create()->id]);
    staffShowPage($this, $foreign)->assertNotFound();
    $this->actingAs($this->staff)->get(route('staff.appointments.show', $foreign->id + 1000))->assertNotFound();
    $unscoped = User::factory()->withCurrentConsent()->create();
    $unscoped->givePermissionTo('appointments.manage');
    staffShowPage($this, staffShowBooking($this), $unscoped)->assertNotFound();
});

it('D-141, D-120: dokter nonaktif 404 bagi petugas, superadmin tetap boleh', function () {
    $appointment = staffShowBooking($this);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->doctor->update(['is_active' => false]);
    staffShowPage($this, $appointment)->assertNotFound();
    staffShowPage($this, $appointment, $admin)->assertOk();
});

it('D-141: tanpa appointments.manage 403 termasuk pasien dan pengguna lain', function () {
    $appointment = staffShowBooking($this);
    foreach ([User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        User::factory()->withCurrentConsent()->create()->assignRole('admin')] as $user) {
        if ($user->hasRole('admin')) {
            Role::findByName('admin')->revokePermissionTo('appointments.manage');
            $user = $user->fresh();
        }
        staffShowPage($this, $appointment, $user)->assertForbidden();
    }
    Role::findByName('doctor')->revokePermissionTo('appointments.manage');
    staffShowPage($this, $appointment, $this->staff->fresh())->assertForbidden();
});

it('D-141: tamu masuk dulu, password sementara dan persetujuan terkini mengunci halaman', function (string $gate) {
    $appointment = staffShowBooking($this);
    $this->get(route('staff.appointments.show', $appointment))->assertRedirect(route('login'));
    if ($gate === 'password') {
        $this->staff->update(['must_change_password' => true]);
    } else {
        Consent::query()->where('user_id', $this->staff->id)->delete();
    }
    staffShowPage($this, $appointment)->assertRedirect(route($gate === 'password' ? 'temporary-password.edit' : 'consent.edit'));
})->with(['password', 'consent']);

it('D-141: membuka detail tidak mengubah data apa pun', function () {
    $appointment = staffShowBooking($this, 'registered');
    $before = $appointment->refresh()->getRawOriginal();
    staffShowPage($this, $appointment)->assertOk();
    expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(0);
    $this->assertDatabaseCount('appointment_events', 0);
    $this->assertDatabaseCount('activity_log', 0);
});
