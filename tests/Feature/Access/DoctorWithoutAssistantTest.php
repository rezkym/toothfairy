<?php

use App\Actions\Queue\CheckInAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Models\User;
use App\Models\Visit;
use Spatie\Activitylog\Models\Activity;

it('TC-50, D-120: dokter tanpa asisten menyetujui dan menolak pendaftaran praktiknya', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $approved = Appointment::factory()->create(['appointment_session_id' => $session->id]);
    $rejected = Appointment::factory()->create(['appointment_session_id' => $session->id]);

    $this->actingAs($owner)->post(route('staff.appointments.approve', $approved), ['whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('staff.appointments.reject', $rejected), ['rejection_reason' => 'Pilih sesi lain', 'whatsapp_send' => false])->assertRedirect()->assertSessionHasNoErrors();

    expect($approved->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($approved->queue_number)->toBe(1)
        ->and($rejected->refresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($session->refresh()->queue_version)->toBe(2);
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('appointment_events', 2);
});

it('TC-50, ACCESS-11: dokter tanpa asisten membuat mengubah dan menonaktifkan jadwal sendiri', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya
    $branch = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->actingAs($owner)->post(route('staff.schedules.store'), [
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 7,
        'start_time' => '08:00', 'end_time' => '10:00', 'session_duration_minutes' => 15, 'default_capacity' => 8,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $schedule = PracticeSchedule::query()->sole();
    $this->patch(route('staff.schedules.update', $schedule), ['default_capacity' => 10, 'is_active' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect($schedule->refresh()->default_capacity)->toBe(10)->and($schedule->is_active)->toBeFalse();
    $this->post(route('staff.schedule-exceptions.store'), ['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10'])->assertRedirect()->assertSessionHasNoErrors();
    $this->patch(route('staff.schedule-exceptions.update', ScheduleException::query()->sole()), ['reason' => 'Cuti'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ScheduleException::query()->sole()->reason)->toBe('Cuti');
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    // D-507, D-514, D-530: sesi terbit langsung saat disimpan dan dibatalkan saat jadwal dinonaktifkan, satu catatan per sesi di luar empat simpanan ini.
    expect(Activity::query()->where('description', 'auto_cancel_session')->count())->toBe(AppointmentSession::query()->where('state', SessionState::Cancelled)->count())
        ->and(Activity::query()->where('description', '!=', 'auto_cancel_session')->count())->toBe(4);
});

it('TC-50, D-147: dokter tanpa asisten check-in, memanggil, dan menyelesaikan antrean sesinya sendiri', function () {
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $owner->doctor()->sole();
    $branch = Branch::factory()->withOpeningHours()->create();
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->running()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $appointment = Appointment::factory()->registered()->create(['appointment_session_id' => $session->id]);

    app(CheckInAppointment::class)->handle($appointment, $owner);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Waiting);
    app(StartAppointmentService::class)->handle($appointment, $owner);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($session->refresh()->current_appointment_id)->toBe($appointment->id);
    app(CompleteAppointment::class)->handle($appointment, $owner);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and($session->refresh()->current_appointment_id)->toBeNull()
        ->and($session->queue_version)->toBe(3)
        ->and(Visit::query()->sole()->finished_at)->not->toBeNull();
    $this->assertDatabaseCount('doctor_assistant_assignments', 0);
    $this->assertDatabaseCount('appointment_events', 3);
});
