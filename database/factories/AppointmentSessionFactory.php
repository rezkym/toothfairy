<?php

namespace Database\Factories;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AppointmentSession> */
class AppointmentSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $startsAt = now('UTC')->addDay()->setTime(8, 0);

        return [
            'doctor_id' => Doctor::factory(),
            'branch_id' => Branch::factory(),
            'practice_schedule_id' => null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'capacity' => 5,
            'state' => SessionState::Open,
            'current_appointment_id' => null,
            'queue_version' => 0,
        ];
    }

    public function running(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now('UTC')->subMinutes(15),
            'ends_at' => now('UTC')->addMinutes(15),
        ]);
    }

    public function finished(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now('UTC')->subMinutes(60),
            'ends_at' => now('UTC')->subMinutes(30),
        ]);
    }

    /** D-232: pasangan dokter–cabang aktif untuk sesi ini (default factory tetap tanpa pasangan). */
    public function withPractice(): static
    {
        return $this->afterCreating(function (AppointmentSession $session): void {
            DoctorBranch::query()->firstOrCreate(
                ['doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id],
                ['is_active' => true],
            );
        });
    }

    public function withCapacity(int $capacity): static
    {
        return $this->state(['capacity' => $capacity]);
    }
}
