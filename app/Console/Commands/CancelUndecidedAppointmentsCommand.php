<?php

namespace App\Console\Commands;

use App\Actions\Appointments\CancelUndecidedAppointments;
use Illuminate\Console\Command;

class CancelUndecidedAppointmentsCommand extends Command
{
    protected $signature = 'app:cancel-undecided-appointments';

    protected $description = 'Batalkan pendaftaran yang belum diputuskan setelah sesi selesai.';

    public function handle(CancelUndecidedAppointments $cancelUndecidedAppointments): int
    {
        $cancelledCount = $cancelUndecidedAppointments->handle();

        $this->info("Pendaftaran yang dibatalkan otomatis: {$cancelledCount}.");

        return self::SUCCESS;
    }
}
