<?php

namespace App\Actions\Appointments;

use App\Actions\Numbering\ReserveNextNumber;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;

class GenerateAppointmentReference
{
    public function __construct(
        private readonly ReserveNextNumber $reserveNextNumber,
    ) {}

    public function handle(AppointmentSession $session): string
    {
        $session->loadMissing('branch');
        $date = ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->format('Ymd');
        // Transaksi pemanggil menyatukan reservasi nomor dengan insert pendaftaran.
        $number = $this->reserveNextNumber->handle('appointment_reference:'.$date);

        return sprintf('BK-%s-%04d', $date, $number);
    }
}
