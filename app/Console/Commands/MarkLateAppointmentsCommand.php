<?php

namespace App\Console\Commands;

use App\Actions\Queue\MarkLateAppointments;
use Illuminate\Console\Command;

class MarkLateAppointmentsCommand extends Command
{
    protected $signature = 'app:mark-late-appointments';

    protected $description = 'Tandai pendaftaran yang terlambat setelah melewati toleransi dokter.';

    public function handle(MarkLateAppointments $markLateAppointments): int
    {
        $markedCount = $markLateAppointments->handle();

        $this->info("Pendaftaran yang ditandai terlambat: {$markedCount}.");

        return self::SUCCESS;
    }
}
