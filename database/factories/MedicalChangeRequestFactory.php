<?php

namespace Database\Factories;

use App\Enums\ChangeRequestStatus;
use App\Enums\MedicalRecordField;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalChangeRequest> */
class MedicalChangeRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'medical_record_id' => MedicalRecord::factory(),
            'requested_by_user_id' => User::factory(),
            'reviewed_by_user_id' => null,
            'base_version' => fn (array $attributes): int => MedicalRecord::query()->whereKey($attributes['medical_record_id'])->firstOrFail()->version,
            'before_values' => [MedicalRecordField::Diagnosis->value => 'Diagnosis awal fiktif'],
            'proposed_values' => [MedicalRecordField::Diagnosis->value => 'Diagnosis usulan fiktif'],
            'reason' => 'Alasan perubahan fiktif',
            'status' => ChangeRequestStatus::Pending,
            'review_note' => null,
            'reviewed_at' => null,
        ];
    }
}
