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
