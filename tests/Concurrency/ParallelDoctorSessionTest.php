<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * PK-22, domains/03-schedule-sessions/data.md §3 (D-100, D-642): dua simpanan serentak untuk dokter yang sama berurutan lewat kunci
 * baris dokter; yang jamnya beririsan hanya satu diterima, yang lain galat validasi (tanpa 500 atau deadlock).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $doctor = $this->owner->doctor()->sole();
    $doctor->update(['late_after_minutes' => 15]); // PK-24, D-648: toleransi terisi agar form Tambah jadwal dan Buat sesi manual tidak memintanya
    [$this->first, $this->second] = Branch::factory()->withOpeningHours()->count(2)->create()->each(
        fn (Branch $branch) => DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]),
    )->all();
    $this->session = fn (Branch $branch, string $start, string $end): array => ['session', [
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'date' => '2036-11-10', 'start_time' => $start, 'end_time' => $end, 'capacity' => 5,
    ]];
    $this->schedule = fn (Branch $branch, string $start, string $end): array => ['schedule', [
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => $start, 'end_time' => $end,
        'session_duration_minutes' => 60, 'default_capacity' => 5, 'is_active' => true,
    ]];
    /** @param list<array{string, array<string, mixed>}> $commands mode dan atribut untuk tiap proses */
    $this->runParallel = function (array $commands): array {
        $results = Process::pool(function (Pool $pool) use ($commands): void {
            foreach ($commands as [$mode, $attributes]) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->input(now()->toIso8601String())->command([
                    PHP_BINARY, base_path('tests/Support/attempt-doctor-session.php'), $mode, (string) $this->owner->id, json_encode($attributes, JSON_THROW_ON_ERROR),
                ]);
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

it('PK-22, D-100, D-642: dua simpanan serentak yang jamnya beririsan untuk satu dokter; tepat satu diterima', function (string $pair) {
    $outputs = ($this->runParallel)([
        $pair === 'dua sesi manual' ? ($this->session)($this->first, '08:00', '10:00') : ($this->schedule)($this->first, '08:00', '10:00'),
        $pair === 'dua jadwal' ? ($this->schedule)($this->second, '09:30', '11:30') : ($this->session)($this->second, '09:30', '11:30'),
    ]);

    $rejected = array_values(array_filter($outputs, fn (array $output): bool => ! $output['accepted']));
    expect($rejected)->toHaveCount(1)
        ->and($rejected[0]['errors']['start_time'][0])->toContain('bertumpang tindih dengan sesi lain dokter ini')
        // D-514: jadwal yang diterima langsung menerbitkan sesinya, jadi yang dihitung simpanan: sesi manual dan jadwal.
        ->and(AppointmentSession::query()->whereNull('practice_schedule_id')->count() + PracticeSchedule::query()->count())->toBe(1);
})->with(['dua sesi manual', 'jadwal dan sesi manual', 'dua jadwal']);

it('PK-25, D-644: dua simpanan serentak dengan jam mulai sama; tepat satu diterima, yang lain galat validasi', function (bool $isReopening) {
    $cancelled = $isReopening ? AppointmentSession::factory()->create([
        'doctor_id' => $this->owner->doctor()->sole()->id, 'branch_id' => $this->first->id, 'state' => SessionState::Cancelled,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 03:00:00',
    ]) : null;

    $outputs = ($this->runParallel)([
        $cancelled === null ? ($this->session)($this->first, '08:00', '10:00') : ['reopen', ['session_id' => $cancelled->id]],
        ($this->session)($this->second, '08:00', '10:00'),
    ]);

    $rejected = array_values(array_filter($outputs, fn (array $output): bool => ! $output['accepted']));
    expect($rejected)->toHaveCount(1)
        ->and($rejected[0]['errors'])->toBe(['start_time' => ['Dokter sudah memiliki sesi pada jam mulai ini. Silakan pilih jam lain.']])
        ->and(AppointmentSession::query()->where('state', '!=', SessionState::Cancelled)->count())->toBe(1);
})->with(['dua sesi manual' => false, 'buka kembali dan sesi manual' => true]);
