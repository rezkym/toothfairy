<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Patient> */
class PatientFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'account_user_id' => null,
            // T1.4 menyediakan penomoran produksi; factory hanya membuat data fiktif berformat glossary §8.
            'medical_record_number' => 'RM-'.now()->format('Y').'-'.fake('id_ID')->unique()->numerify('#####'),
            'name' => fake('id_ID')->name(),
            'phone' => '628'.fake('id_ID')->numerify('#########'),
            'relationship_to_account' => null,
            'nik' => null,
            'birth_date' => null,
            'gender' => null,
            'address' => null,
            'created_by_user_id' => null,
        ];
    }
}
