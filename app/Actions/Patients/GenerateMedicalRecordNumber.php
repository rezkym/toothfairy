<?php

namespace App\Actions\Patients;

use App\Actions\Numbering\ReserveNextNumber;
use App\Support\ClinicClock;

class GenerateMedicalRecordNumber
{
    public function __construct(
        private readonly ReserveNextNumber $reserveNextNumber,
    ) {}

    public function handle(): string
    {
        $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;
        // Transaksi pemanggil menyatukan reservasi nomor dengan insert pasien.
        $number = $this->reserveNextNumber->handle('medical_record:'.$year);

        return sprintf('RM-%d-%05d', $year, $number);
    }
}
