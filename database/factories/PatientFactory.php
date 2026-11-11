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
            // Format glossary §8; angka 50000-99999 dipisah dari nomor urut produksi (ReserveNextNumber mulai dari 1)
            // agar tidak bentrok dengan pasien buatan CreatePatient [D-146].
            'medical_record_number' => 'RM-'.now()->format('Y').'-'.fake('id_ID')->unique()->numberBetween(50000, 99999),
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
