<?php

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

// domains/04-booking/backend.md §2 (field `reason` ubah jadwal petugas) [D-316 (a), OQ-72]. Test lama RescheduleAppointmentTest tidak diubah.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->assistant = User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create();
    $oldSession = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 04:00:00']);
    $this->target = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => '2036-11-11 03:00:00', 'ends_at' => '2036-11-11 04:00:00']);
    $this->old = Appointment::factory()->registered()->for($oldSession, 'session')->create();
    $this->move = fn (array $payload = []) => $this->actingAs($this->assistant)
        ->postJson(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id, ...$payload]);
    $this->cancelEvent = fn (): AppointmentEvent => AppointmentEvent::query()->where('appointment_id', $this->old->id)
        ->where('event_type', AppointmentEventType::StatusChanged)->where('to_status', AppointmentStatus::Cancelled)->sole();
    $this->replacement = fn (): Appointment => Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->sole();
});

it('D-316 (a): reason tersimpan di audit dan digabung di event pembatalan; cancellation_reason tetap teks otomatis', function () {
    ($this->move)(['reason' => 'Dokter berhalangan'])->assertCreated();
    $new = ($this->replacement)();
    $audit = Activity::query()->where('description', 'reschedule_appointment')->sole();
    expect($audit->properties['reason'])->toBe('Dokter berhalangan')->and($audit->properties['method'])->toBe('staff_override')
        ->and(($this->cancelEvent)()->reason)->toBe("Dipindahkan ke {$new->reference_number}: Dokter berhalangan")
        ->and($this->old->refresh()->cancellation_reason)->toBe("Dipindahkan ke {$new->reference_number}");
});

it('D-434: tanpa alasan (04-booking/spec.md §4.7 butir 4) ditolak 422 kunci reason tanpa perubahan apa pun', function (array $payload) {
    $queueVersion = $this->target->queue_version;
    $audits = Activity::query()->count();
    $events = AppointmentEvent::query()->count();

    ($this->move)($payload)->assertUnprocessable()->assertJsonValidationErrors('reason');

    expect(Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->exists())->toBeFalse()
        ->and($this->old->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Activity::query()->count())->toBe($audits)
        ->and(AppointmentEvent::query()->count())->toBe($events)
        ->and($this->target->refresh()->queue_version)->toBe($queueVersion);
})->with([
    'tanpa field' => [[]],
    'null' => [['reason' => null]],
    'kosong' => [['reason' => '']],
    'spasi saja' => [['reason' => '   ']],
]);

it('D-434: jalur halaman (Inertia) tanpa alasan kembali dengan galat sesi kunci reason', function () {
    $this->actingAs($this->assistant)
        ->post(route('staff.appointments.reschedule', $this->old), ['whatsapp_send' => false, 'appointment_session_id' => $this->target->id])
        ->assertSessionHasErrors('reason');
    expect(Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->exists())->toBeFalse();
});

it('D-434: pasien yang pindah jadwal sendiri tidak diminta alasan', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);
    $this->old->update(['patient_id' => $patient->id, 'created_by_user_id' => $owner->id]);
    $this->actingAs($owner)
        ->post(route('patient.appointments.reschedule', $this->old), ['appointment_session_id' => $this->target->id])
        ->assertSessionHasNoErrors();
    expect(Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->sole()->status)->toBe(AppointmentStatus::PendingApproval);
});

it('D-316 (a): reason lebih dari 255 karakter atau bukan string ditolak 422 tanpa perubahan', function (mixed $reason) {
    ($this->move)(['reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors('reason');
    expect($this->old->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(Appointment::query()->where('rescheduled_from_appointment_id', $this->old->id)->exists())->toBeFalse();
})->with([
    '256 karakter' => [str_repeat('a', 256)],
    'array' => [['a']],
]);

it('D-316 (a), keputusan orchestrator (opsi A): reason 255 karakter diterima; audit utuh, teks event dipotong ≤255 dengan rujukan utuh di depan', function () {
    $reason = str_repeat('a', 254).'z';
    ($this->move)(['reason' => $reason])->assertCreated();
    $new = ($this->replacement)();
    $event = ($this->cancelEvent)()->reason;
    expect(Activity::query()->where('description', 'reschedule_appointment')->sole()->properties['reason'])->toBe($reason)
        ->and(mb_strlen($event))->toBe(255)
        ->and($event)->toStartWith("Dipindahkan ke {$new->reference_number}: aaa")->toEndWith('…')
        ->and($this->old->refresh()->cancellation_reason)->toBe("Dipindahkan ke {$new->reference_number}");
});

it('D-316 (a): reason yang masih muat tidak dipotong', function () {
    $new = fn () => ($this->replacement)();
    $reason = str_repeat('b', 200);
    ($this->move)(['reason' => $reason])->assertCreated();
    expect(($this->cancelEvent)()->reason)->toBe("Dipindahkan ke {$new()->reference_number}: {$reason}");
});

it('D-316 (a): persetujuan permintaan pasien tetap memakai teks otomatis tanpa reason', function () {
    $this->old->update(['status' => AppointmentStatus::Registered]);
    $pending = Appointment::factory()->pendingApproval()->for($this->target, 'session')->create(['patient_id' => $this->old->patient_id, 'rescheduled_from_appointment_id' => $this->old->id]);
    $this->actingAs($this->assistant)->postJson(route('staff.appointments.approve', $pending), ['whatsapp_send' => false])->assertRedirect();
    expect(($this->cancelEvent)()->reason)->toBe("Dipindahkan ke {$pending->reference_number}");
});
