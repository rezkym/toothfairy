<?php

use App\Actions\Queue\MarkLateAppointments;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * D-150, MT-T5.2-01 (QUEUE-06, QUEUE-12; TC-24, TC-43; domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu BR-18); DL-16): `registered` → `late` oleh sistem.
 * Sesi 01:00–02:00 UTC, toleransi dokter 15 menit → batas biasa 01:15.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:20:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['late_after_minutes' => 15]);
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->nextNumber = 0;
    $this->makeAppointment = fn (array $attributes = [], ?AppointmentSession $session = null): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => ($session ?? $this->session)->id, 'approved_at' => '2036-11-09 03:00:00',
        'queue_number' => ++$this->nextNumber, 'sort_order' => $this->nextNumber, ...$attributes,
    ]);
});

it('TC-24/QUEUE-06: registered yang melewati batas menjadi late dengan event aktor null dan versi +1', function () {
    $appointment = ($this->makeAppointment)(['queue_number' => 3, 'sort_order' => 5]);

    $count = app(MarkLateAppointments::class)->handle();

    $appointment->refresh();
    expect($count)->toBe(1)
        ->and($appointment->status)->toBe(AppointmentStatus::Late)
        ->and($appointment->queue_number)->toBe(3)->and($appointment->sort_order)->toBe(5)
        ->and($appointment->checked_in_at)->toBeNull()
        ->and($this->session->refresh()->queue_version)->toBe(5);
    $event = AppointmentEvent::query()->sole();
    expect($event->event_type->value)->toBe('status_changed')
        ->and($event->appointment_id)->toBe($appointment->id)
        ->and($event->from_status)->toBe(AppointmentStatus::Registered)
        ->and($event->to_status)->toBe(AppointmentStatus::Late)
        ->and($event->actor_user_id)->toBeNull()
        ->and($event->reason)->toBeNull()
        ->and($event->occurred_at->equalTo(now()))->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
});

it('TC-24, domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu Q43): tepat di batas belum terlambat; satu detik sesudahnya terlambat', function () {
    $appointment = ($this->makeAppointment)();

    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:15:00', 'UTC'));
    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:15:01', 'UTC'));
    expect(app(MarkLateAppointments::class)->handle())->toBe(1)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('TC-24: sebelum sesi dimulai tidak ada yang terlambat', function () {
    $appointment = ($this->makeAppointment)();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:30:00', 'UTC'));

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('TC-43, domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi (dulu BR-18): disetujui saat sesi berjalan → batas dihitung dari waktu persetujuan', function () {
    // Disetujui 01:10 + 15 = 01:25. Pada 01:20 belum terlambat, pada 01:25:01 terlambat.
    $appointment = ($this->makeAppointment)(['approved_at' => '2036-11-10 01:10:00']);

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:25:00', 'UTC'));
    expect(app(MarkLateAppointments::class)->handle())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:25:01', 'UTC'));
    expect(app(MarkLateAppointments::class)->handle())->toBe(1)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('TC-24, domains/05-queue/spec.md §3 QUEUE-12 (dulu Q44): Tidak Hadir tidak pernah berubah otomatis dan status lain tidak disentuh', function (AppointmentStatus $status) {
    $appointment = ($this->makeAppointment)(['status' => $status]);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 05:00:00', 'UTC'));

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($appointment->refresh()->status)->toBe($status)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    AppointmentStatus::PendingApproval, AppointmentStatus::Waiting, AppointmentStatus::InService, AppointmentStatus::Late,
    AppointmentStatus::NoShow, AppointmentStatus::Completed, AppointmentStatus::Cancelled, AppointmentStatus::Rejected,
]);

it('D-150: toleransi dokter null (belum dikonfigurasi) tidak dievaluasi', function () {
    $this->doctor->update(['late_after_minutes' => null]);
    $appointment = ($this->makeAppointment)();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 09:00:00', 'UTC'));

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('DL-16: perubahan toleransi dokter langsung berlaku tanpa sinkronisasi data', function () {
    $appointment = ($this->makeAppointment)();
    $this->doctor->update(['late_after_minutes' => 30]);

    expect(app(MarkLateAppointments::class)->handle())->toBe(0);

    $this->doctor->update(['late_after_minutes' => 10]);
    expect(app(MarkLateAppointments::class)->handle())->toBe(1)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Late);
});

it('D-150: idempoten — dijalankan ulang tidak menulis event atau versi lagi', function () {
    ($this->makeAppointment)();

    expect(app(MarkLateAppointments::class)->handle())->toBe(1)
        ->and(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and(AppointmentEvent::query()->count())->toBe(1)
        ->and($this->session->refresh()->queue_version)->toBe(5);
});

it('D-150/D-125: versi sesi +1 per appointment dan semua sesi kandidat diproses dengan toleransi dokter masing-masing', function () {
    ($this->makeAppointment)();
    ($this->makeAppointment)();
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $otherDoctor->update(['late_after_minutes' => 60]);
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id]);
    $otherSession = AppointmentSession::factory()->create([
        'doctor_id' => $otherDoctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 0,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $notYet = ($this->makeAppointment)([], $otherSession);

    expect(app(MarkLateAppointments::class)->handle())->toBe(2)
        ->and($this->session->refresh()->queue_version)->toBe(6)
        ->and($otherSession->refresh()->queue_version)->toBe(0)
        ->and($notYet->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-150: dengan argumen sesi hanya sesi itu yang dievaluasi', function () {
    $mine = ($this->makeAppointment)();
    $otherSession = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 01:30:00',
    ]);
    $other = ($this->makeAppointment)([], $otherSession);

    expect(app(MarkLateAppointments::class)->handle($this->session))->toBe(1)
        ->and($mine->refresh()->status)->toBe(AppointmentStatus::Late)
        ->and($other->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('D-150: command app:mark-late-appointments menandai dan mencetak jumlahnya', function () {
    $appointment = ($this->makeAppointment)();

    $this->artisan('app:mark-late-appointments')
        ->expectsOutput('Pendaftaran yang ditandai terlambat: 1.')->assertSuccessful();
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Late);

    $this->artisan('app:mark-late-appointments')
        ->expectsOutput('Pendaftaran yang ditandai terlambat: 0.')->assertSuccessful();
});

it('QUEUE-06: schedule:list menampilkan cron tiap menit tanpa menjalankan Action', function () {
    $appointment = ($this->makeAppointment)();

    expect(Artisan::call('schedule:list'))->toBe(0)
        ->and(preg_replace('/\s+/', ' ', Artisan::output()))->toContain('* * * * *', 'app:mark-late-appointments')
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
});

it('domains/05-queue/spec.md §Evaluasi Terlambat dalam aplikasi, D-150: membuka halaman antrean mengevaluasi sesi terpilih lebih dulu — baris, hitungan, dan versi mutakhir', function () {
    $appointment = ($this->makeAppointment)(['queue_number' => 1]);
    $this->actingAs($this->staff);

    $this->get(route('staff.queue.show', ['session_id' => $this->session->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->where('counts.late', 1)->where('counts.registered', 0)
            ->where('appointments.0.status', 'late')->where('session.queue_version', 5));
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Late)
        ->and(AppointmentEvent::query()->sole()->actor_user_id)->toBeNull();
});

it('D-150: halaman antrean tanpa sesi tidak error saat evaluasi', function () {
    $this->session->delete();
    $this->actingAs($this->staff);

    $this->get(route('staff.queue.show'))->assertOk()->assertInertia(fn ($page) => $page->where('session', null));
});

it('D-494, D-637: sesi Dibatalkan atau Ditutup tidak diproses — status tetap Terdaftar, tanpa event, versi tetap', function (SessionState $state) {
    $this->session->update(['state' => $state]);
    $appointment = ($this->makeAppointment)();

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and(app(MarkLateAppointments::class)->handle($this->session))->toBe(0)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([SessionState::Cancelled, SessionState::Closed]);

it('D-494, D-637: sesi Dibuka tetap diproses sementara sesi Dibatalkan dan Ditutup lain dilewati', function () {
    $cancelled = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => SessionState::Cancelled,
        'starts_at' => '2036-11-10 00:30:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $closed = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => SessionState::Closed,
        'starts_at' => '2036-11-10 00:40:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $open = ($this->makeAppointment)();
    $skipped = [($this->makeAppointment)([], $cancelled), ($this->makeAppointment)([], $closed)];

    expect(app(MarkLateAppointments::class)->handle())->toBe(1)
        ->and($open->refresh()->status)->toBe(AppointmentStatus::Late)
        ->and($skipped[0]->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($skipped[1]->refresh()->status)->toBe(AppointmentStatus::Registered);
    expect(AppointmentEvent::query()->sole()->appointment_id)->toBe($open->id);
});

it('D-494, D-637: sesi yang menjadi Dibatalkan setelah terpilih sebagai kandidat diperiksa ulang setelah kunci dan dilewati', function () {
    $appointment = ($this->makeAppointment)();
    $cancelledOnce = false;
    DB::listen(function ($query) use (&$cancelledOnce): void {
        if (! $cancelledOnce && str_contains($query->sql, 'from `appointment_sessions`') && str_contains($query->sql, 'exists')) {
            $cancelledOnce = true;
            DB::table('appointment_sessions')->where('id', $this->session->id)->update(['state' => SessionState::Cancelled->value]);
        }
    });

    expect(app(MarkLateAppointments::class)->handle())->toBe(0)
        ->and($cancelledOnce)->toBeTrue()
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('D-637, D-536: sesi lintas tengah malam yang Dibuka tetap dievaluasi seperti sesi lain', function () {
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'state' => SessionState::Open,
        'starts_at' => '2036-11-10 13:00:00', 'ends_at' => '2036-11-10 18:00:00',
    ]);
    $appointment = ($this->makeAppointment)(['approved_at' => '2036-11-09 03:00:00'], $session);
    // 17.30 UTC = 00.30 Selasa waktu Jakarta, setelah tengah malam lokal tetapi sebelum ends_at; batas 13.15 sudah lewat.
    $this->travelTo(CarbonImmutable::parse('2036-11-10 17:30:00', 'UTC'));

    expect(app(MarkLateAppointments::class)->handle($session))->toBe(1)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Late);
});
