<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Visit> */
class VisitFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            // Disalin dari pendaftaran dan sesinya (domains/06-clinical-records/data.md §1.1).
            'patient_id' => fn (array $attributes): int => Appointment::query()->whereKey($attributes['appointment_id'])->firstOrFail()->patient_id,
            'doctor_id' => fn (array $attributes): int => Appointment::query()->with('session')->whereKey($attributes['appointment_id'])->firstOrFail()->session->doctor_id,
            'branch_id' => fn (array $attributes): int => Appointment::query()->with('session')->whereKey($attributes['appointment_id'])->firstOrFail()->session->branch_id,
            'started_at' => now('UTC'),
            'finished_at' => null,
        ];
    }
}
