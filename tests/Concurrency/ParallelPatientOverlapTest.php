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
 * PK-31, domains/04-booking/data.md §3 (D-631): dua permintaan paralel untuk pasien yang sama di dua sesi yang beririsan berurutan
 * lewat kunci baris pasien; hanya satu diterima, yang lain ditolak dengan galat validasi (tanpa 500 atau deadlock).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 10:00:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->owner = User::factory()->patientWithSelfProfile()->create();
    $this->patient = Patient::factory()->create(['account_user_id' => $this->owner->id]);
    $this->makeSession = function (string $startsAt, string $endsAt, ?int $doctorId = null): AppointmentSession {
        $doctor = $doctorId === null ? User::factory()->doctor()->create()->doctor()->sole() : null;
        $branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $doctorId ?? $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
        ]);
        DoctorBranch::factory()->create(['doctor_id' => $session->doctor_id, 'branch_id' => $branch->id]);

        return $session;
    };
    /** @param list<list<string>> $commands argumen skrip untuk tiap proses */
    $this->runParallel = function (array $commands): array {
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as $arguments) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([PHP_BINARY, base_path('tests/Support/attempt-overlap-booking.php'), ...$arguments]);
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

it('D-631, BOOK-03: dua proses mendaftarkan pasien yang sama ke dua sesi berbeda yang beririsan; hanya satu diterima', function () {
    $first = ($this->makeSession)('2036-11-20 02:00:00', '2036-11-20 04:00:00');
    $second = ($this->makeSession)('2036-11-20 03:00:00', '2036-11-20 05:00:00');

    $outputs = ($this->runParallel)([
        ['book', (string) $first->id, (string) $this->patient->id],
        ['book', (string) $second->id, (string) $this->patient->id],
    ]);

    $accepted = array_values(array_filter($outputs, fn (array $output): bool => $output['accepted']));
    $rejected = array_values(array_filter($outputs, fn (array $output): bool => ! $output['accepted']));
    expect($accepted)->toHaveCount(1)->and($rejected)->toHaveCount(1)
        ->and(array_keys($rejected[0]['errors']))->toBe(['patient_id'])
        ->and($rejected[0]['errors']['patient_id'][0])->toContain($this->patient->name)->toContain('sudah punya pendaftaran lain di jam yang sama')
        ->and(Appointment::query()->where('patient_id', $this->patient->id)->whereIn('status', AppointmentStatus::overlapBlockingValues())->count())->toBe(1);
});

it('D-631, D-633: geser jam sesi pasien bersamaan dengan pendaftaran pasien yang sama ke sesi lain; tidak keduanya lolos', function () {
    $doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $shifted = ($this->makeSession)('2036-11-20 06:00:00', '2036-11-20 07:00:00', $doctorUser->doctor()->sole()->id);
    $booked = ($this->makeSession)('2036-11-20 02:00:00', '2036-11-20 04:00:00');
    Appointment::factory()->create([
        'patient_id' => $this->patient->id, 'appointment_session_id' => $shifted->id,
        'status' => AppointmentStatus::Registered, 'created_by_user_id' => $this->owner->id,
    ]);
    $otherPatient = Patient::factory()->create(['account_user_id' => $this->owner->id]);
    unset($otherPatient);

    // Sesi $shifted (13.00-14.00 WIB) digeser ke 10.00-11.00 WIB (03:00-04:00 UTC) yang beririsan dengan $booked (02:00-04:00 UTC).
    $outputs = ($this->runParallel)([
        ['shift', (string) $shifted->id, (string) $doctorUser->id, '2036-11-20', '10:00', '11:00'],
        ['book', (string) $booked->id, (string) $this->patient->id],
    ]);

    $shiftedNow = $shifted->refresh();
    $bookedCount = Appointment::query()->where('patient_id', $this->patient->id)->where('appointment_session_id', $booked->id)->count();
    $overlapping = $shiftedNow->starts_at->lessThan($booked->ends_at) && $shiftedNow->ends_at->greaterThan($booked->starts_at);
    expect(array_filter($outputs, fn (array $output): bool => $output['accepted']))->toHaveCount(1)
        ->and($overlapping && $bookedCount === 1)->toBeFalse();
});
