<?php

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

/*
| PK-20, D-517, D-662 (domains/01-auth-account/data.md §3): dua petugas menyimpan pasien baru dengan NIK yang sama pada saat bersamaan;
| indeks unik database membuat hanya satu berhasil dan yang lain mendapat galat isian NIK, bukan galat 500.
*/
it('C1, D-517, D-662: dua proses membuat pasien ber-NIK sama serentak; tepat satu berhasil', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    expect(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $registrations = collect(range(1, 2))->map(function (): array {
        $doctor = User::factory()->doctor()->create()->doctor()->sole();
        $branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id,
            'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00']);

        return [(string) User::factory()->assistantOf($doctor, $branch)->create()->id, (string) $session->id];
    });
    $patientCount = Patient::query()->count();
    $markers = [tempnam(sys_get_temp_dir(), 'nik'), tempnam(sys_get_temp_dir(), 'nik')];
    array_map(unlink(...), $markers);

    try {
        $results = Process::pool(function (Pool $pool) use ($registrations, $markers): void {
            foreach ($registrations as $index => [$actorId, $sessionId]) {
                $pool->path(base_path())->env([
                    'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                    'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
                ])->command([PHP_BINARY, base_path('tests/Support/attempt-same-nik.php'), now()->toIso8601String(), $actorId, $sessionId,
                    '1371010101800001', $markers[$index], $markers[1 - $index]]);
            }
        })->start()->wait();
    } finally {
        array_map(unlink(...), array_filter($markers, is_file(...)));
    }

    $outputs = [];
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $outputs[] = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    }
    expect(array_column($outputs, 'accepted'))->toEqualCanonicalizing([true, false])
        ->and(array_merge(...array_column($outputs, 'errors')))->toBe(['nik' => ['NIK ini sudah dipakai pasien lain.']])
        ->and(Patient::query()->count())->toBe($patientCount + 1)
        ->and(Appointment::query()->count())->toBe(1);
});
