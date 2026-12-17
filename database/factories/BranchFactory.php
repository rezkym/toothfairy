<?php

namespace Database\Factories;

use App\Enums\IsoWeekday;
use App\Models\Branch;
use App\Models\BranchOpeningHour;
use App\Models\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'clinic_id' => Clinic::factory(),
            'name' => fake('id_ID')->city(),
            'address' => fake('id_ID')->address(),
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ];
    }

    /**
     * Jam buka mingguan tujuh hari ISO, 00.00–23.59 jam lokal cabang, agar setiap jam sesi di test lama berada di dalam jam buka (PK-58).
     * Bawaan factory tetap tanpa jam buka supaya keadaan "belum diatur" tidak tersembunyi.
     */
    public function withOpeningHours(string $opensAt = '00:00', string $closesAt = '23:59'): static
    {
        return $this->afterCreating(function (Branch $branch) use ($opensAt, $closesAt): void {
            foreach (IsoWeekday::values() as $day) {
                BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => $opensAt, 'closes_at' => $closesAt]);
            }
        });
    }
}
