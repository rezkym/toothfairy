<?php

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
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 2,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->appointment = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting,
        'queue_number' => 2, 'sort_order' => 2, 'checked_in_at' => '2036-11-10 00:50:00',
    ]);
});

it('QUEUE-04/10, DL-36, D-147: panggil waiting menjadi in_service, membuat visit, set pointer, event, versi +1', function () {
    $result = app(StartAppointmentService::class)->handle($this->appointment, $this->staff);

    $appointment = $this->appointment->refresh();
    expect($result->id)->toBe($appointment->id)
        ->and($appointment->status)->toBe(AppointmentStatus::InService)
        ->and($appointment->checked_in_at->equalTo(CarbonImmutable::parse('2036-11-10 00:50:00', 'UTC')))->toBeTrue()
        ->and($appointment->queue_number)->toBe(2)->and($appointment->sort_order)->toBe(2)
        ->and($this->session->refresh()->current_appointment_id)->toBe($appointment->id)
        ->and($this->session->queue_version)->toBe(3);
    $visit = Visit::query()->sole();
    expect($visit->appointment_id)->toBe($appointment->id)
        ->and($visit->patient_id)->toBe($appointment->patient_id)
        ->and($visit->doctor_id)->toBe($this->doctor->id)
        ->and($visit->branch_id)->toBe($this->branch->id)
        ->and($visit->started_at->equalTo(now()))->toBeTrue()
        ->and($visit->finished_at)->toBeNull()
        ->and($appointment->visit->is($visit))->toBeTrue();
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->from_status)->toBe(AppointmentStatus::Waiting)
        ->and($event->to_status)->toBe(AppointmentStatus::InService)
        ->and($event->actor_user_id)->toBe($this->staff->id)
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('QUEUE-04, D-48: panggil dari status selain waiting ditolak 422 tanpa visit, pointer, event, atau versi', function (AppointmentStatus $status) {
    $this->appointment->update(['status' => $status]);
    $before = $this->appointment->refresh()->getRawOriginal();

    try {
        app(StartAppointmentService::class)->handle($this->appointment, $this->staff);
        $this->fail('Transisi ilegal harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'status' => [sprintf('Status pendaftaran tidak dapat diubah dari "%s" ke "Sedang Diperiksa".', $status->label())],
        ]);
    }

    expect($this->appointment->refresh()->getRawOriginal())->toBe($before)
        ->and($this->session->refresh()->queue_version)->toBe(2)
        ->and($this->session->current_appointment_id)->toBeNull();
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(fn () => array_values(array_filter(
    AppointmentStatus::cases(),
    fn (AppointmentStatus $status): bool => $status !== AppointmentStatus::Waiting,
)));

it('DL-36, D-147: hanya satu in_service per sesi — panggil berikutnya ditolak selama pasien lain masih diperiksa', function (bool $pointerSet) {
    $serving = Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::InService, 'queue_number' => 1, 'sort_order' => 1,
    ]);
    // D-147: dicek dari status appointment pada sesi terkunci, bukan hanya pointer.
    $this->session->update(['current_appointment_id' => $pointerSet ? $serving->id : null]);

    try {
        app(StartAppointmentService::class)->handle($this->appointment, $this->staff);
        $this->fail('Panggil saat masih ada yang diperiksa harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'status' => ['Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.'],
        ]);
    }

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($this->session->refresh()->queue_version)->toBe(2)
        ->and($this->session->current_appointment_id)->toBe($pointerSet ? $serving->id : null);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['pointer terisi' => true, 'pointer kosong' => false]);

it('DL-36, D-147: in_service di sesi lain tidak menghalangi, pasien completed tidak menghalangi, urutan sort_order tidak diwajibkan', function () {
    Appointment::factory()->registered()->create(['status' => AppointmentStatus::InService]);
    Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Completed, 'queue_number' => 1, 'sort_order' => 1,
    ]);
    Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 3, 'sort_order' => 1,
    ]);

    app(StartAppointmentService::class)->handle($this->appointment, $this->staff);

    expect($this->appointment->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->session->refresh()->current_appointment_id)->toBe($this->appointment->id);
});

it('QUEUE-04, D-147: model basi dibaca ulang setelah kunci sehingga panggil ganda tidak membuat visit kedua', function () {
    $stale = Appointment::query()->findOrFail($this->appointment->id);
    app(StartAppointmentService::class)->handle($this->appointment, $this->staff);

    expect(fn () => app(StartAppointmentService::class)->handle($stale, $this->staff))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('visits', 1);
    $this->assertDatabaseCount('appointment_events', 1);
    expect($this->session->refresh()->queue_version)->toBe(3);
});
