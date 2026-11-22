<?php

namespace Database\Factories;

use App\Enums\PeriodontalSite;
use App\Models\PeriodontalMeasurement;
use App\Models\User;
use App\Models\Visit;
use App\Support\FdiTooth;
use App\Support\PeriodontalMeasurements;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PeriodontalMeasurement> */
class PeriodontalMeasurementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'patient_id' => fn (array $attributes): int => Visit::query()->whereKey($attributes['visit_id'])->firstOrFail()->patient_id,
            'tooth_number' => fake()->randomElement(FdiTooth::permanentNumbers()),
            'site' => fake()->randomElement(PeriodontalSite::cases()),
            'probing_depth_mm' => fake()->numberBetween(PeriodontalMeasurements::PROBING_DEPTH_MIN, PeriodontalMeasurements::PROBING_DEPTH_MAX),
            'recession_mm' => fake()->numberBetween(PeriodontalMeasurements::RECESSION_MIN, PeriodontalMeasurements::RECESSION_MAX),
            'bleeding' => false,
            'plaque' => false,
            'pus' => false,
            'tartar' => false,
            'recorded_by_user_id' => User::factory(),
            'superseded_at' => null,
        ];
    }

    public function superseded(?DateTimeInterface $at = null): static
    {
        return $this->state(fn (): array => ['superseded_at' => $at ?? now()]);
    }
}
