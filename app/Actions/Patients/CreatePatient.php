<?php

namespace App\Actions\Patients;

use App\Actions\Numbering\ReserveNextNumber;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;

class CreatePatient
{
    public function __construct(
        private readonly ReserveNextNumber $reserveNextNumber,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes): Patient
    {
        return DB::transaction(function () use ($attributes): Patient {
            $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;
            $number = $this->reserveNextNumber->handle('medical_record:'.$year);

            return Patient::query()->create([
                ...$attributes,
                'medical_record_number' => sprintf('RM-%d-%05d', $year, $number),
            ]);
        });
    }
}
