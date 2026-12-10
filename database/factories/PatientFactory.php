<?php

namespace Database\Factories;

use App\Actions\Patients\GenerateMedicalRecordNumber;
use App\Models\Patient;
use Database\Factories\Concerns\ReservesNumberOnStore;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<Patient> */
class PatientFactory extends Factory
{
    /** @use ReservesNumberOnStore<Patient> */
    use ReservesNumberOnStore;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'account_user_id' => null,
            // D-547: bernomor saat disimpan lewat GenerateMedicalRecordNumber (ReservesNumberOnStore).
            'medical_record_number' => null,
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

    /** @param  Patient  $model */
    protected function reserveNumber(Model $model): void
    {
        $model->medical_record_number ??= app(GenerateMedicalRecordNumber::class)->handle();
    }
}
