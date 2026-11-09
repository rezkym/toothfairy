<?php

namespace App\Console\Commands;

use App\Actions\Schedules\GenerateSessions;
use Illuminate\Console\Command;

class GenerateSessionsCommand extends Command
{
    protected $signature = 'app:generate-sessions';

    protected $description = 'Terbitkan sesi otomatis berdasarkan jadwal praktik.';

    public function handle(GenerateSessions $generateSessions): int
    {
        $createdCount = $generateSessions->handle();

        $this->info("Sesi baru yang diterbitkan: {$createdCount}.");

        return self::SUCCESS;
    }
}
