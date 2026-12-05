<?php

namespace Database\Seeders;

use App\Models\Clinic;
use Illuminate\Database\Seeder;

class ClinicSeeder extends Seeder
{
    public function run(): void
    {
        $clinic = Clinic::query()->firstOrCreate(['name' => 'Klinik Dr. Edrizal Anis']);

        $clinic->branches()->firstOrCreate(['name' => config('clinic.pilot_branch_name')]);
    }
}
