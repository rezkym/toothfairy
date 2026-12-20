<?php

use App\Console\Commands\CancelUndecidedAppointmentsCommand;
use App\Console\Commands\GenerateSessionsCommand;
use App\Console\Commands\MarkLateAppointmentsCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(GenerateSessionsCommand::class)->dailyAt('01:00');
Schedule::command(CancelUndecidedAppointmentsCommand::class)->everyMinute();
Schedule::command(MarkLateAppointmentsCommand::class)->everyMinute();
// Harian 03:00 zona klinik (di luar jam praktik). `--force` agar tidak menunggu konfirmasi di production [D-220 (4)].
Schedule::command('activitylog:clean', ['--force'])->dailyAt('03:00')->timezone(config('clinic.timezone'));
// Harian 03:00 zona klinik: catatan pengiriman WhatsApp melewati masa simpannya, terpisah dari catatan aktivitas [D-827].
Schedule::command('app:clean-whatsapp-delivery-attempts')->dailyAt('03:00')->timezone(config('clinic.timezone'));
// Periksa sambungan setiap nomor WhatsApp; kunci kedaluwarsa 5 menit [D-915, D-923].
Schedule::command('app:check-whatsapp-connections')->everyMinute()->withoutOverlapping(5);
