<?php

use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:40:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 9,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->appointment = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::InService,
    ]);
    $this->visit = Visit::factory()->create([
        'appointment_id' => $this->appointment->id, 'patient_id' => $this->appointment->patient_id,
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'started_at' => '2036-11-10 01:15:00', 'finished_at' => null,
    ]);
    $this->session->update(['current_appointment_id' => $this->appointment->id]);
});

it('QUEUE-04/10, D-147: selesai in_service menjadi completed, finished_at, pointer null, event, versi +1', function () {
    $result = app(CompleteAppointment::class)->handle($this->appointment, $this->staff);

    $appointment = $this->appointment->refresh();
    expect($result->id)->toBe($appointment->id)
        ->and($appointment->status)->toBe(AppointmentStatus::Completed)
        ->and($this->session->refresh()->current_appointment_id)->toBeNull()
        ->and($this->session->queue_version)->toBe(10);
    $visit = $this->visit->refresh();
    expect($visit->finished_at->equalTo(now()))->toBeTrue()
        ->and($visit->started_at->equalTo(CarbonImmutable::parse('2036-11-10 01:15:00', 'UTC')))->toBeTrue();
    $this->assertDatabaseCount('visits', 1);
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->from_status)->toBe(AppointmentStatus::InService)
        ->and($event->to_status)->toBe(AppointmentStatus::Completed)
        ->and($event->actor_user_id)->toBe($this->staff->id)
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-147: pointer yang menunjuk appointment lain dibiarkan', function () {
    $other = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 2, 'sort_order' => 2,
    ]);
    $this->session->update(['current_appointment_id' => $other->id]);

    app(CompleteAppointment::class)->handle($this->appointment, $this->staff);

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($this->session->refresh()->current_appointment_id)->toBe($other->id);
});

it('D-147: visit tidak ada membatalkan selesai tanpa membuat visit baru', function () {
    $this->visit->delete();

    expect(fn () => app(CompleteAppointment::class)->handle($this->appointment, $this->staff))->toThrow(ModelNotFoundException::class);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->session->refresh()->queue_version)->toBe(9)
        ->and($this->session->current_appointment_id)->toBe($this->appointment->id);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('QUEUE-04, D-48: selesai dari status selain in_service ditolak 422 tanpa efek samping', function (AppointmentStatus $status) {
    $this->appointment->update(['status' => $status]);
    $before = $this->appointment->refresh()->getRawOriginal();

    try {
        app(CompleteAppointment::class)->handle($this->appointment, $this->staff);
        $this->fail('Transisi ilegal harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'status' => [sprintf('Status pendaftaran tidak dapat diubah dari "%s" ke "Selesai".', $status->label())],
        ]);
    }

    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(9)
        ->and($this->session->current_appointment_id)->toBe($this->appointment->id)
        ->and($this->visit->refresh()->finished_at)->toBeNull();
    $this->assertDatabaseCount('appointment_events', 0);
})->with(fn () => array_values(array_filter(
    AppointmentStatus::cases(),
    fn (AppointmentStatus $status): bool => $status !== AppointmentStatus::InService,
)));

it('DL-36, D-147: setelah selesai pasien berikutnya dapat dipanggil', function () {
    $next = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 2, 'sort_order' => 2,
    ]);

    app(CompleteAppointment::class)->handle($this->appointment, $this->staff);
    app(StartAppointmentService::class)->handle($next, $this->staff);

    expect($next->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->session->refresh()->current_appointment_id)->toBe($next->id)
        ->and($this->session->queue_version)->toBe(11);
    $this->assertDatabaseCount('visits', 2);
});
