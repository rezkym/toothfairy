<?php

use App\Actions\Queue\CheckInAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:30:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->appointment = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'queue_number' => 3, 'sort_order' => 5,
    ]);
});

it('QUEUE-04/10, D-147: check-in registered atau late menjadi waiting dengan checked_in_at, event, dan versi +1', function (string $from) {
    $this->appointment->update(['status' => $from]);

    $result = app(CheckInAppointment::class)->handle($this->appointment, $this->staff);

    $appointment = $this->appointment->refresh();
    expect($result->id)->toBe($appointment->id)
        ->and($appointment->status)->toBe(AppointmentStatus::Waiting)
        ->and($appointment->checked_in_at->equalTo(now()))->toBeTrue()
        ->and($appointment->queue_number)->toBe(3)->and($appointment->sort_order)->toBe(5)
        ->and($this->session->refresh()->queue_version)->toBe(5)
        ->and($this->session->current_appointment_id)->toBeNull();
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->appointment_id)->toBe($appointment->id)
        ->and($event->from_status->value)->toBe($from)
        ->and($event->to_status)->toBe(AppointmentStatus::Waiting)
        ->and($event->actor_user_id)->toBe($this->staff->id)
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['registered', 'late']);

it('D-494, D-635: check-in diterima di dalam hari sesi — sebelum mulai, saat berjalan, dan sesudah berakhir pada hari yang sama', function (string $time) {
    $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    app(CheckInAppointment::class)->handle($this->appointment, $this->staff);
    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Waiting);
})->with(['2036-11-09 17:00:00', '2036-11-10 00:00:00', '2036-11-10 01:30:00', '2036-11-10 02:30:00', '2036-11-10 16:59:59']);

it('D-494, D-635: check-in di luar hari sesi (zona Asia/Jakarta, hari sesi 10 November 2036) ditolak 422 tanpa efek samping', function (string $time) {
    $this->travelTo(CarbonImmutable::parse($time, 'UTC'));

    try {
        app(CheckInAppointment::class)->handle($this->appointment, $this->staff);
        $this->fail('Check-in di luar hari sesi harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ['Aksi ini hanya bisa dilakukan pada hari sesi, Senin, 10 November 2036.']]);
    }

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Registered)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['2036-11-09 16:59:59', '2036-11-10 17:00:00']);

it('QUEUE-04, D-48: check-in dari status selain registered/late ditolak 422 tanpa efek samping', function (AppointmentStatus $status) {
    $this->appointment->update(['status' => $status]);
    $before = $this->appointment->refresh()->getRawOriginal();

    try {
        app(CheckInAppointment::class)->handle($this->appointment, $this->staff);
        $this->fail('Transisi ilegal harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'status' => [sprintf('Status pendaftaran tidak dapat diubah dari "%s" ke "Menunggu".', $status->label())],
        ]);
    }

    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(fn () => array_values(array_filter(
    AppointmentStatus::cases(),
    fn (AppointmentStatus $status): bool => ! in_array($status, [AppointmentStatus::Registered, AppointmentStatus::Late], true),
)));

it('QUEUE-04, D-147: model basi dibaca ulang setelah kunci sehingga check-in ganda ditolak', function () {
    $stale = Appointment::query()->findOrFail($this->appointment->id);
    app(CheckInAppointment::class)->handle($this->appointment, $this->staff);

    expect(fn () => app(CheckInAppointment::class)->handle($stale, $this->staff))->toThrow(ValidationException::class);
    expect($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 1);
});
