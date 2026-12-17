<?php

use App\Actions\Queue\CallNextAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
| Jam mulai praktik sebenarnya (D-713; domains/05-queue/spec.md §Jadwal mundur di antrean; domains/03-schedule-sessions/data.md §1):
| Panggil pertama pada sesi mengisi `actual_started_at` sama dengan `visits.started_at`; Panggil berikutnya tidak mengubahnya.
| Rabu 16 Desember 2026 WIB, sesi drg. Sari 09.00–12.00.
*/

beforeEach(function () {
    $this->at = fn (string $local) => $this->travelTo(CarbonImmutable::parse($local, 'Asia/Jakarta')->utc());
    ($this->at)('2026-12-16 09:45');
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $this->staff->doctor()->sole();
    $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id,
        'starts_at' => CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 12:00', 'Asia/Jakarta')->utc(),
    ]);
    $this->waiting = fn (int $number): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => $number, 'sort_order' => $number,
    ]);
});

it('D-713: Panggil pertama mengisi jam mulai praktik sebenarnya sama dengan visits.started_at', function () {
    $first = ($this->waiting)(1);

    app(StartAppointmentService::class)->handle($first, $this->staff);

    $startedAt = Visit::query()->where('appointment_id', $first->id)->sole()->started_at;
    expect($this->session->refresh()->actual_started_at->toISOString())->toBe($startedAt->toISOString())
        ->and($startedAt->toISOString())->toBe(CarbonImmutable::parse('2026-12-16 09:45', 'Asia/Jakarta')->utc()->toISOString());
});

it('D-713: Panggil kedua dan Panggil berikutnya tidak mengubah jam mulai praktik sebenarnya', function () {
    $first = ($this->waiting)(1);
    ($this->waiting)(2);
    $third = ($this->waiting)(3);
    app(StartAppointmentService::class)->handle($first, $this->staff);
    $actualStart = $this->session->refresh()->actual_started_at->toISOString();

    ($this->at)('2026-12-16 10:05');
    app(CompleteAppointment::class)->handle($first, $this->staff);
    app(CallNextAppointment::class)->handle($this->session, $this->staff);
    expect($this->session->refresh()->actual_started_at->toISOString())->toBe($actualStart);

    ($this->at)('2026-12-16 10:30');
    app(CompleteAppointment::class)->handle(Appointment::query()->where('status', AppointmentStatus::InService)->sole(), $this->staff);
    app(StartAppointmentService::class)->handle($third, $this->staff);
    expect($this->session->refresh()->actual_started_at->toISOString())->toBe($actualStart);
});

it('D-713: Panggil yang ditolak tidak mengisi jam mulai praktik sebenarnya', function () {
    $first = ($this->waiting)(1);
    ($this->at)('2026-12-17 09:00');

    expect(fn () => app(StartAppointmentService::class)->handle($first, $this->staff))->toThrow(ValidationException::class);

    expect($this->session->refresh()->actual_started_at)->toBeNull();
});
