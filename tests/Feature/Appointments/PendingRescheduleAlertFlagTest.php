<?php

use App\Enums\AppointmentStatus;
use App\Http\Resources\PatientAppointmentDetailResource;
use App\Http\Resources\StaffAppointmentDetailResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * MT-T11.4-01 (OQ-36, D-239, D-241): `has_pending_reschedule` (flag alert "permintaan ubah jadwal menunggu persetujuan")
 * false bila pendaftaran asal sudah Dibatalkan/Tidak Hadir; status lain tidak berubah; `can_reschedule` tidak berubah
 * perilakunya (D-131, D-138, D-141) walau flag alert berubah.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    // D-266: `can_reschedule` petugas benar hanya bagi pengubah jadwal (asisten), bukan dokter.
    $this->registrar = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->self = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 08:00:00', 'ends_at' => '2036-11-10 09:00:00',
    ]);
    $this->target = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-11 08:00:00', 'ends_at' => '2036-11-11 09:00:00',
    ]);
    $this->nextQueueNumber = 1;
    $this->origin = function (AppointmentStatus $status, bool $withPending = true): Appointment {
        $origin = Appointment::factory()->registered()->create([
            'patient_id' => $this->self->id, 'appointment_session_id' => $this->session->id, 'status' => $status, 'created_by_user_id' => $this->owner->id,
            'queue_number' => $this->nextQueueNumber++, 'sort_order' => $this->nextQueueNumber,
        ]);
        if ($withPending) {
            Appointment::factory()->pendingApproval()->create([
                'patient_id' => $this->self->id, 'appointment_session_id' => $this->target->id,
                'rescheduled_from_appointment_id' => $origin->id, 'created_by_user_id' => $this->owner->id,
            ]);
        }

        return $origin;
    };
    $this->resolveAs = fn (User $user, $resource): array => $resource->resolve(tap(Request::create('/'), fn (Request $request) => $request->setUserResolver(fn () => $user)));
});

dataset('origin statuses', [
    'pending_approval' => [AppointmentStatus::PendingApproval, true],
    'rejected' => [AppointmentStatus::Rejected, true],
    'registered' => [AppointmentStatus::Registered, true],
    'waiting' => [AppointmentStatus::Waiting, true],
    'in_service' => [AppointmentStatus::InService, true],
    'completed' => [AppointmentStatus::Completed, true],
    'late' => [AppointmentStatus::Late, true],
    'no_show' => [AppointmentStatus::NoShow, false],
    'cancelled' => [AppointmentStatus::Cancelled, false],
]);

it('OQ-36: Resource pasien — has_pending_reschedule false bila asal Dibatalkan/Tidak Hadir, status lain tetap true; can_reschedule false (ada permintaan) di semua status', function (AppointmentStatus $status, bool $expected) {
    $origin = ($this->origin)($status);

    $data = ($this->resolveAs)($this->owner, new PatientAppointmentDetailResource($origin->load('patient', 'session.doctor', 'session.branch')));

    expect($data['has_pending_reschedule'])->toBe($expected)->and($data['can_reschedule'])->toBeFalse();
})->with('origin statuses');

it('OQ-36: Resource petugas — has_pending_reschedule false bila asal Dibatalkan/Tidak Hadir, status lain tetap true; can_reschedule false (ada permintaan) di semua status', function (AppointmentStatus $status, bool $expected) {
    $origin = ($this->origin)($status);

    $data = ($this->resolveAs)($this->staff, new StaffAppointmentDetailResource($origin->load('patient', 'visit', 'session.doctor', 'session.branch')));

    expect($data['has_pending_reschedule'])->toBe($expected)->and($data['can_reschedule'])->toBeFalse();
})->with('origin statuses');

it('OQ-36: tanpa permintaan ubah jadwal, flag false dan can_reschedule tidak berubah (pasien Terdaftar sebelum batas, petugas Terdaftar/Terlambat)', function () {
    $registered = ($this->origin)(AppointmentStatus::Registered, withPending: false);
    $late = ($this->origin)(AppointmentStatus::Late, withPending: false);

    $patient = ($this->resolveAs)($this->owner, new PatientAppointmentDetailResource($registered->load('patient', 'session.doctor', 'session.branch')));
    $staffRegistered = ($this->resolveAs)($this->registrar, new StaffAppointmentDetailResource($registered->load('patient', 'visit', 'session.doctor', 'session.branch')));
    $staffLate = ($this->resolveAs)($this->registrar, new StaffAppointmentDetailResource($late->load('patient', 'visit', 'session.doctor', 'session.branch')));

    expect($patient['has_pending_reschedule'])->toBeFalse()->and($patient['can_reschedule'])->toBeTrue()
        ->and($staffRegistered['has_pending_reschedule'])->toBeFalse()->and($staffRegistered['can_reschedule'])->toBeTrue()
        ->and($staffLate['has_pending_reschedule'])->toBeFalse()->and($staffLate['can_reschedule'])->toBeTrue();
});

it('OQ-36: halaman detail petugas (HTTP) — asal Dibatalkan dengan permintaan menunggu tidak memicu alert; asal Terdaftar tetap memicu', function () {
    $cancelled = ($this->origin)(AppointmentStatus::Cancelled);
    $registered = ($this->origin)(AppointmentStatus::Registered);

    $this->actingAs($this->staff)->get(route('staff.appointments.show', $cancelled))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', false)->where('appointment.can_reschedule', false)->etc());
    $this->actingAs($this->staff)->get(route('staff.appointments.show', $registered))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', true)->where('appointment.can_reschedule', false)->etc());
});

it('OQ-36: halaman detail pasien (HTTP) — asal Tidak Hadir dengan permintaan menunggu tidak memicu alert; asal Terdaftar tetap memicu', function () {
    $noShow = ($this->origin)(AppointmentStatus::NoShow);
    $registered = ($this->origin)(AppointmentStatus::Registered);

    $this->actingAs($this->owner)->get(route('patient.appointments.show', $noShow))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', false)->where('appointment.can_reschedule', false)->etc());
    $this->actingAs($this->owner)->get(route('patient.appointments.show', $registered))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('appointment.has_pending_reschedule', true)->where('appointment.can_reschedule', false)->etc());
});
