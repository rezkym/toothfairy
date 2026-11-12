<?php

namespace Database\Factories;

use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use App\Support\FdiTooth;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OdontogramEntry> */
class OdontogramEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'patient_id' => fn (array $attributes): int => Visit::query()->whereKey($attributes['visit_id'])->firstOrFail()->patient_id,
            'tooth_number' => fake('id_ID')->randomElement([...FdiTooth::permanentNumbers(), ...FdiTooth::primaryNumbers()]),
            'surface' => null,
            'tooth_condition_id' => ToothCondition::factory(),
            'note' => null,
            'recorded_by_user_id' => User::factory(),
            'superseded_at' => null,
        ];
    }

    /** Entri yang sudah diganti penyimpanan berikutnya (riwayat) [D-179]. */
    public function superseded(?DateTimeInterface $at = null): static
    {
        return $this->state(fn (): array => ['superseded_at' => $at ?? now()]);
    }
}
