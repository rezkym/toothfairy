<?php

namespace Database\Factories;

use App\Enums\MedicalRecordField;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordVisibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalRecordVisibility> */
class MedicalRecordVisibilityFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'medical_record_id' => MedicalRecord::factory(),
            'field_key' => MedicalRecordField::Diagnosis,
            'is_visible_to_patient' => false,
            'changed_by_user_id' => User::factory(),
        ];
    }
}
