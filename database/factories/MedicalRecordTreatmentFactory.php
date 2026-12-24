<?php

namespace Database\Factories;

use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Treatment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalRecordTreatment> */
class MedicalRecordTreatmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'medical_record_id' => MedicalRecord::factory(),
            'treatment_id' => Treatment::factory(),
            // Salinan nama tindakan yang dipilih.
            'treatment_name' => fn (array $attributes): string => Treatment::query()->whereKey($attributes['treatment_id'])->firstOrFail()->name,
            'recorded_by_user_id' => User::factory(),
            'superseded_at' => null,
        ];
    }
}
