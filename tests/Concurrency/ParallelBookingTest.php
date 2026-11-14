<?php

use App\Actions\Appointments\CreateOnlineAppointment;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

it('TC-17/18, BOOK-03/04: hanya satu booking paralel diterima tanpa kelebihan kuota atau pasien ganda', function (bool $samePatient) {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $owner = User::factory()->create();
    $owner->assignRole('patient');
    $session = AppointmentSession::factory()->withPractice()->withCapacity(5)->create();
    $initialBookings = $samePatient ? 0 : 4;
    for ($index = 0; $index < $initialBookings; $index++) {
        $patient = Patient::factory()->create(['account_user_id' => $owner->id]);
        app(CreateOnlineAppointment::class)->handle($owner, $patient, $session);
    }
    $patients = $samePatient
        ? Patient::factory()->count(1)->create(['account_user_id' => $owner->id])
        : Patient::factory()->count(64)->create(['account_user_id' => $owner->id]);
    $patientIds = $samePatient ? [$patients->sole()->id, $patients->sole()->id] : $patients->modelKeys();

    $results = Process::pool(function (Pool $pool) use ($session, $patientIds): void {
        foreach ($patientIds as $patientId) {
            $pool->path(base_path())->env([
                'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
            ])->input(now()->toIso8601String())->command([
                PHP_BINARY, base_path('tests/Support/attempt-booking.php'), (string) $session->id, (string) $patientId,
            ]);
        }
    })->start()->wait();

    $outcomes = [];
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $output = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');
        $outcomes[] = $output['accepted'];
        if (! $output['accepted']) {
            $expectedErrors = $samePatient
                ? ['patient_id' => [$patients->sole()->name.' sudah terdaftar di sesi ini (Menunggu Persetujuan)']]
                : ['appointment_session_id' => ['Kuota sesi ini sudah penuh. Silakan pilih sesi lain.']];
            expect($output['errors'])->toBe($expectedErrors);
        }
    }

    expect(array_filter($outcomes))->toHaveCount(1);
    expect($session->appointments()->consumingCapacity()->count())->toBe($initialBookings + 1)
        ->and($session->appointments()->where('status', AppointmentStatus::PendingApproval)->count())->toBe($initialBookings + 1)
        ->and($session->fresh()->queue_version)->toBe($initialBookings + 1);
    foreach (array_unique($patientIds) as $patientId) {
        expect(Appointment::query()->where('appointment_session_id', $session->id)
            ->where('patient_id', $patientId)->consumingCapacity()->count())->toBeLessThanOrEqual(1);
    }
    $this->assertDatabaseCount('appointments', $initialBookings + 1);
    $this->assertDatabaseCount('appointment_events', $initialBookings + 1);
})->with([
    'TC-17: 64 proses untuk satu slot tersisa' => false,
    'TC-18: dua proses untuk pasien sama dengan kuota masih cukup' => true,
]);
