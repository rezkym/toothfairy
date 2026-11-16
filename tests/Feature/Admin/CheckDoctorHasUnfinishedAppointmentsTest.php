<?php

use App\Actions\Admin\CheckDoctorHasUnfinishedAppointments;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
});

it('D-213/229: mendeteksi hanya status belum selesai pada sesi yang belum lewat', function (AppointmentStatus $status, bool $expected) {
    $session = AppointmentSession::factory()->create(['ends_at' => now()->addHour()]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => $status]);
    expect(app(CheckDoctorHasUnfinishedAppointments::class)->handle($session->doctor))->toBe($expected);
})->with([
    [AppointmentStatus::PendingApproval, true], [AppointmentStatus::Registered, true],
    [AppointmentStatus::Waiting, true], [AppointmentStatus::Late, true], [AppointmentStatus::InService, true],
    [AppointmentStatus::Completed, false], [AppointmentStatus::Cancelled, false],
    [AppointmentStatus::Rejected, false], [AppointmentStatus::NoShow, false],
]);

it('D-213/229: sesi tepat berakhir atau lewat tidak dihitung', function (int $minutes) {
    $session = AppointmentSession::factory()->create(['ends_at' => now()->subMinutes($minutes)]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting]);
    expect(app(CheckDoctorHasUnfinishedAppointments::class)->handle($session->doctor))->toBeFalse();
})->with([0, 1]);

it('D-229: cabang mempersempit pencarian dan dokter lain tidak dihitung', function () {
    $session = AppointmentSession::factory()->create(['ends_at' => now()->addHour()]);
    Appointment::factory()->create(['appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting]);
    $otherBranch = Branch::factory()->create();
    $otherDoctor = Doctor::factory()->create();
    $action = app(CheckDoctorHasUnfinishedAppointments::class);
    expect($action->handle($session->doctor))->toBeTrue()
        ->and($action->handle($session->doctor, $session->branch_id))->toBeTrue()
        ->and($action->handle($session->doctor, $otherBranch->id))->toBeFalse()
        ->and($action->handle($otherDoctor))->toBeFalse();
});
