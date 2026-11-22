<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\PatientDentitionPreference;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;

it('D-253: dua penyimpanan pertama dari kunjungan berbeda berbagi satu preferensi pasien', function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    $patient = Patient::factory()->create();
    $doctor = User::factory()->doctor()->create();
    $sessionFactory = AppointmentSession::factory()->for($doctor->doctor()->sole());
    $writes = [];
    foreach (['primary' => $sessionFactory->create(), 'mixed' => $sessionFactory->running()->create()] as $dentition => $session) {
        $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient))->create();
        $writes[$dentition] = (string) $visit->id;
    }

    $processes = DB::transaction(function () use ($patient, $doctor, $writes) {
        // Tahan kedua proses dengan induk yang sama sampai keduanya siap menulis.
        Patient::query()->lockForUpdate()->findOrFail($patient->id);
        $processes = Process::pool(function (Pool $pool) use ($doctor, $writes): void {
            foreach ($writes as $dentition => $visitId) {
                $pool->as($dentition)->path(base_path())->timeout(15)->env([
                    'APP_ENV' => 'testing',
                    'APP_MAINTENANCE_DRIVER' => 'file',
                    'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing',
                    'DB_URL' => '',
                    'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync',
                    'SESSION_DRIVER' => 'array',
                ])->command([PHP_BINARY, base_path('tests/Support/set-patient-dentition.php'), $visitId, (string) $doctor->id, $dentition]);
            }
        })->start();

        foreach ($processes as $process) {
            $result = $process->waitUntil(fn (string $type, string $output): bool => $type === 'out' && str_contains($output, 'ready'));
            expect($result->output())->toContain('ready');
        }

        return $processes;
    });

    foreach ($processes->wait() as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput())
            ->and($result->output())->toContain('saved');
    }

    $preference = PatientDentitionPreference::query()->whereBelongsTo($patient)->sole();
    $changes = Activity::query()->where('description', 'update_patient_dentition')->orderBy('id')->get();
    expect($changes)->toHaveCount(2)
        ->and($changes->first()->properties->get('old'))->toBeNull()
        ->and($changes->last()->properties->get('old'))->toBe($changes->first()->properties->get('new'))
        ->and($changes->map(fn (Activity $change): string => $change->properties->get('new'))->all())->toEqualCanonicalizing(array_keys($writes))
        ->and($preference->dentition->value)->toBe($changes->last()->properties->get('new'));
});
