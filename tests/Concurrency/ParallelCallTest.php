<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * PK-34, domains/05-queue/data.md §3 (D-638): dua Panggil paralel untuk dokter yang sama di dua sesi, atau untuk pasien yang sama
 * di dua sesi dokter berbeda, berurutan lewat kunci dokter, sesi, lalu baris pasien; hanya satu diterima, yang lain ditolak dengan
 * galat validasi (tanpa 500 atau deadlock).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->makeDoctor = function (): User {
        return User::factory()->doctor()->withCurrentConsent()->create();
    };
    $this->makeWaiting = function (User $doctorUser, string $startsAt, string $endsAt, ?Patient $patient = null): Appointment {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
        $doctor = $doctorUser->doctor()->sole();
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
        ]);

        return Appointment::factory()->registered()->for($patient ?? Patient::factory())->create([
            'appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting, 'queue_number' => 1, 'sort_order' => 1,
        ]);
    };
    /** @param list<list<string>> $commands argumen skrip untuk tiap proses */
    $this->runParallel = function (array $commands): array {
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $arguments) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([PHP_BINARY, base_path('tests/Support/attempt-call.php'), ...$arguments]);
            }
        })->start()->wait();

        $outputs = [];
        foreach ($results as $result) {
            expect($result->exitCode())->toBe(0, $result->errorOutput());
            $output = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
            expect($output['database'])->toBe('toothfairy_poli_gigi_testing');
            $outputs[] = $output;
        }

        return $outputs;
    };
});

it('D-638 (c), D-496: dua Panggil paralel untuk dokter yang sama di dua sesi; hanya satu diterima', function (string $mode) {
    $doctorUser = ($this->makeDoctor)();
    $first = ($this->makeWaiting)($doctorUser, '2036-11-10 01:00:00', '2036-11-10 02:00:00');
    $second = ($this->makeWaiting)($doctorUser, '2036-11-10 03:00:00', '2036-11-10 04:00:00');
    $target = fn (Appointment $appointment): string => (string) ($mode === 'start' ? $appointment->id : $appointment->appointment_session_id);

    $outputs = ($this->runParallel)([
        [$mode, $target($first), (string) $doctorUser->id],
        [$mode, $target($second), (string) $doctorUser->id],
    ]);

    $accepted = array_values(array_filter($outputs, fn (array $output): bool => $output['accepted']));
    $rejected = array_values(array_filter($outputs, fn (array $output): bool => ! $output['accepted']));
    expect($accepted)->toHaveCount(1)->and($rejected)->toHaveCount(1)
        ->and(array_keys($rejected[0]['errors']))->toBe(['status'])
        ->and($rejected[0]['errors']['status'][0])->toContain('masih Sedang Diperiksa')
        ->and(Appointment::query()->where('status', AppointmentStatus::InService)->count())->toBe(1)
        ->and(DB::table('visits')->count())->toBe(1);
})->with(['Panggil' => 'start', 'Panggil berikutnya' => 'call-next']);

it('D-638 (c), D-509: dua Panggil paralel untuk pasien yang sama di dua sesi dokter berbeda; hanya satu diterima', function (string $mode) {
    $patient = Patient::factory()->create();
    $doctorOne = ($this->makeDoctor)();
    $doctorTwo = ($this->makeDoctor)();
    $first = ($this->makeWaiting)($doctorOne, '2036-11-10 01:00:00', '2036-11-10 02:00:00', $patient);
    $second = ($this->makeWaiting)($doctorTwo, '2036-11-10 03:00:00', '2036-11-10 04:00:00', $patient);
    $target = fn (Appointment $appointment): string => (string) ($mode === 'start' ? $appointment->id : $appointment->appointment_session_id);

    $outputs = ($this->runParallel)([
        [$mode, $target($first), (string) $doctorOne->id],
        [$mode, $target($second), (string) $doctorTwo->id],
    ]);

    $accepted = array_values(array_filter($outputs, fn (array $output): bool => $output['accepted']));
    $rejected = array_values(array_filter($outputs, fn (array $output): bool => ! $output['accepted']));
    expect($accepted)->toHaveCount(1)->and($rejected)->toHaveCount(1)
        ->and(array_keys($rejected[0]['errors']))->toBe(['status'])
        ->and($rejected[0]['errors']['status'][0])->toContain($patient->name)->toContain('sedang diperiksa di')
        ->and(Appointment::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::InService)->count())->toBe(1)
        ->and(DB::table('visits')->count())->toBe(1);
})->with(['Panggil' => 'start', 'Panggil berikutnya' => 'call-next']);
