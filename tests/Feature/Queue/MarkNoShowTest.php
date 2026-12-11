<?php

use App\Actions\Queue\MarkAppointmentNoShow;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * D-152, MT-T5.3-01 (domains/05-queue/spec.md §3 QUEUE-05 (dulu BR-19, Q44), QUEUE-07; TC-22, TC-44; domains/05-queue/spec.md §5):
 * petugas menandai Tidak Hadir kapan saja; antrean lanjut; kuota tidak dibuka.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]);
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = fn (AppointmentStatus $status, int $number, ?int $sortOrder = null, string $name = 'Nadia Putri'): Appointment => Appointment::factory()->registered()
        ->for(Patient::factory()->state(['name' => $name]))->create([
            'appointment_session_id' => $this->session->id, 'status' => $status, 'queue_number' => $number,
            'sort_order' => $sortOrder ?? $number, 'checked_in_at' => $status === AppointmentStatus::Waiting ? '2036-11-10 01:05:00' : null,
        ]);
});

it('domains/05-queue/spec.md §3 QUEUE-05 (dulu Q44): registered, late, atau waiting menjadi no_show dengan event, aktor, dan versi +1', function (AppointmentStatus $from) {
    $appointment = ($this->makeRow)($from, 3, 5);
    $checkedInAt = $appointment->refresh()->checked_in_at?->toISOString();

    $result = app(MarkAppointmentNoShow::class)->handle($appointment, $this->staff);

    $appointment->refresh();
    expect($result->id)->toBe($appointment->id)
        ->and($appointment->status)->toBe(AppointmentStatus::NoShow)
        ->and($appointment->queue_number)->toBe(3)->and($appointment->sort_order)->toBe(5)
        ->and($appointment->checked_in_at?->toISOString())->toBe($checkedInAt)
        ->and($this->session->refresh()->queue_version)->toBe(5)
        ->and($this->session->current_appointment_id)->toBeNull();
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->appointment_id)->toBe($appointment->id)
        ->and($event->from_status)->toBe($from)
        ->and($event->to_status)->toBe(AppointmentStatus::NoShow)
        ->and($event->actor_user_id)->toBe($this->staff->id)
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting]);

it('TC-44, QUEUE-05: boleh sebelum batas toleransi, sebelum sesi mulai, dan sesudah sesi berakhir, tercatat di event', function (string $time) {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 '.$time, 'UTC'));
    // Sesi 01:00, toleransi 15 menit → batas 01:15; 01:05 masih di bawah batas (belum Terlambat).
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);

    app(MarkAppointmentNoShow::class)->handle($appointment, $this->staff);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::NoShow);
    $event = AppointmentEvent::query()->sole();
    expect($event->from_status)->toBe(AppointmentStatus::Registered)->and($event->to_status)->toBe(AppointmentStatus::NoShow)
        ->and($event->actor_user_id)->toBe($this->staff->id)->and($event->occurred_at->equalTo(now()))->toBeTrue();
})->with(['00:30:00', '01:05:00', '01:15:00', '02:30:00']);

it('domains/04-booking/spec.md §4.2: Tidak Hadir tetap memakai kuota dan tidak membuka slot', function () {
    ($this->makeRow)(AppointmentStatus::Registered, 1);
    $appointment = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $count = fn (): int => Appointment::query()->consumingCapacity()->where('appointment_session_id', $this->session->id)->count();
    expect($count())->toBe(2);

    app(MarkAppointmentNoShow::class)->handle($appointment, $this->staff);

    expect($count())->toBe(2)->and($this->session->refresh()->capacity)->toBe($this->session->capacity);
});

it('QUEUE-04, D-48: Tidak Hadir dari status selain registered/late/waiting ditolak 422 tanpa efek samping', function (AppointmentStatus $status) {
    $appointment = ($this->makeRow)($status, 1);
    $before = $appointment->refresh()->getRawOriginal();

    try {
        app(MarkAppointmentNoShow::class)->handle($appointment, $this->staff);
        $this->fail('Transisi ilegal harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'status' => [sprintf('Status pendaftaran tidak dapat diubah dari "%s" ke "Tidak Hadir".', $status->label())],
        ]);
    }

    expect($appointment->refresh()->getRawOriginal())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Rejected, AppointmentStatus::InService, AppointmentStatus::Completed,
    AppointmentStatus::NoShow, AppointmentStatus::Cancelled,
]);

it('QUEUE-04, D-147: model basi dibaca ulang setelah kunci sehingga Tidak Hadir ganda ditolak', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $stale = Appointment::query()->findOrFail($appointment->id);
    app(MarkAppointmentNoShow::class)->handle($appointment, $this->staff);

    expect(fn () => app(MarkAppointmentNoShow::class)->handle($stale, $this->staff))->toThrow(ValidationException::class);
    expect($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 1);
});

it('TC-22, QUEUE-07: pasien Tidak Hadir tidak memblokir; Panggil berikutnya memanggil pasien menunggu berikutnya', function () {
    $absent = ($this->makeRow)(AppointmentStatus::Waiting, 1, 1, 'Pasien Absen');
    $next = ($this->makeRow)(AppointmentStatus::Waiting, 2, 2, 'Rina Aulia');
    $this->actingAs($this->staff)->from('/staff/queue')->post(route('staff.appointments.no-show', $absent))
        ->assertRedirect('/staff/queue')->assertSessionHasNoErrors();

    $this->post(route('staff.queue.call-next', $this->session))->assertRedirect()->assertSessionHasNoErrors();

    expect($absent->refresh()->status)->toBe(AppointmentStatus::NoShow)
        ->and($next->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->session->refresh()->current_appointment_id)->toBe($next->id);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Memanggil pasien Rina Aulia (nomor 2).']));
});

it('QUEUE-05, D-152: route no-show memberi toast, mengabaikan body, dan tercatat', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Late, 4);
    $this->actingAs($this->staff)->from('/staff/queue?session_id='.$this->session->id)
        ->post(route('staff.appointments.no-show', $appointment), ['status' => 'completed', 'queue_number' => 99, 'reason' => 'abaikan'])
        ->assertRedirect('/staff/queue?session_id='.$this->session->id)->assertSessionHasNoErrors();

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::NoShow)->and($appointment->queue_number)->toBe(4)
        ->and($this->session->refresh()->queue_version)->toBe(5);
    expect(AppointmentEvent::query()->sole()->reason)->toBeNull();
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pasien Nadia Putri (nomor 4) ditandai tidak hadir.']));
});

it('D-48, D-152: Tidak Hadir dari status ilegal lewat HTTP memberi 422 key status tanpa perubahan', function (AppointmentStatus $status) {
    $appointment = ($this->makeRow)($status, 1);
    $this->actingAs($this->staff)->postJson(route('staff.appointments.no-show', $appointment))
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($appointment->refresh()->status)->toBe($status)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([AppointmentStatus::InService, AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::Cancelled]);

it('D-148, D-152: tanpa login diarahkan ke login dan tanpa queue.manage 403 tanpa perubahan', function () {
    $appointment = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $this->post(route('staff.appointments.no-show', $appointment))->assertRedirect(route('login'));

    $outsider = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($outsider)->postJson(route('staff.appointments.no-show', $appointment))->assertForbidden();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});
