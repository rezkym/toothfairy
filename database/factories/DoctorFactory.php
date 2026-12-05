<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Doctor> */
class DoctorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'display_name' => 'drg. '.fake('id_ID')->name(),
            'speciality' => null,
            'late_after_minutes' => null,
            'is_active' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Doctor $doctor): void {
            $doctor->user()->firstOrFail()->assignRole('doctor');
        });
    }
}
