<?php

namespace Database\Factories;

use App\Models\MedicalRecord;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalRecord> */
class MedicalRecordFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'complaint' => null,
            'findings' => null,
            'diagnosis' => null,
            'treatment' => null,
            'medication' => null,
            'summary' => null,
            'recommendation' => null,
            'internal_note' => null,
            'version' => 1,
            'updated_by_user_id' => null,
        ];
    }
}
