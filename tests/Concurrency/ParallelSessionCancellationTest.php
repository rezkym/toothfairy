<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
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
 * PK-27, domains/04-booking/data.md §3 (D-645): pembatalan sesi berurutan dengan Panggil dan pendaftaran daring lewat kunci dokter,
 * sesi, lalu baris pasien. Siapa pun yang lebih dulu, sesi Dibatalkan tidak pernah memuat pendaftaran yang masih berjalan.
 */
beforeEach(function () {
    // Hari sesi sudah mulai (07.30 WIB) dan sesi belum: Panggil dan pembatalan sama-sama sah.
    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:30:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->makeSession = function (): AppointmentSession {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
        $doctorId = $this->staff->doctor()->sole()->id;
        DoctorBranch::factory()->create(['doctor_id' => $doctorId, 'branch_id' => $branch->id]);

        return AppointmentSession::factory()->create([
            'doctor_id' => $doctorId, 'branch_id' => $branch->id, 'starts_at' => '2026-12-21 01:00:00', 'ends_at' => '2026-12-21 05:00:00',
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
                ])->input(now()->toIso8601String())->command([PHP_BINARY, base_path('tests/Support/attempt-session-cancellation.php'), ...$arguments]);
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

it('PK-27, D-512, D-645: pembatalan sesi lawan Panggil; hanya satu diterima dan sesi Dibatalkan tidak punya pasien Sedang Diperiksa', function (bool $cancelFirst) {
    $session = ($this->makeSession)();
    $appointment = Appointment::factory()->registered()->for(Patient::factory())->create([
        'appointment_session_id' => $session->id, 'status' => AppointmentStatus::Waiting,
    ]);
    $commands = [
        'cancel' => ['cancel', (string) $session->id, (string) $this->staff->id],
        'call' => ['call', (string) $appointment->id, (string) $this->staff->id],
    ];
    $modes = $cancelFirst ? ['cancel', 'call'] : ['call', 'cancel'];

    $outputs = array_combine($modes, ($this->runParallel)(array_map(fn (string $mode): array => $commands[$mode], $modes)));

    expect($outputs['cancel']['accepted'])->toBe(! $outputs['call']['accepted']);
    if ($outputs['cancel']['accepted']) {
        expect($session->refresh()->state)->toBe(SessionState::Cancelled)
            ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and(DB::table('visits')->count())->toBe(0)
            ->and(DB::table('appointment_events')->count())->toBe(1);
    } else {
        expect($session->refresh()->state)->toBe(SessionState::Open)
            ->and($appointment->refresh()->status)->toBe(AppointmentStatus::InService)
            ->and($outputs['cancel']['errors']['state'][0])->toContain($appointment->patient->name)->toContain('sedang diperiksa');
    }
})->with(['pembatalan dimulai dulu' => true, 'Panggil dimulai dulu' => false]);

it('PK-27, D-645: pembatalan sesi lawan pendaftaran daring; tidak ada pendaftaran berjalan tertinggal di sesi Dibatalkan', function (bool $cancelFirst) {
    $session = ($this->makeSession)();
    $owner = User::factory()->patientWithSelfProfile()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);
    $existing = Appointment::factory()->registered()->for(Patient::factory())->create(['appointment_session_id' => $session->id]);
    $commands = [
        'cancel' => ['cancel', (string) $session->id, (string) $this->staff->id],
        'book' => ['book', (string) $session->id, (string) $patient->id],
    ];
    $modes = $cancelFirst ? ['cancel', 'book'] : ['book', 'cancel'];

    $outputs = array_combine($modes, ($this->runParallel)(array_map(fn (string $mode): array => $commands[$mode], $modes)));

    expect($outputs['cancel']['accepted'])->toBeTrue()
        ->and($session->refresh()->state)->toBe(SessionState::Cancelled)
        ->and($existing->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(Appointment::query()->where('appointment_session_id', $session->id)->whereIn('status', AppointmentStatus::overlapBlockingValues())->count())->toBe(0)
        ->and(Appointment::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::Cancelled)->count())->toBe($outputs['book']['accepted'] ? 1 : 0);
})->with(['pembatalan dimulai dulu' => true, 'pendaftaran dimulai dulu' => false]);
