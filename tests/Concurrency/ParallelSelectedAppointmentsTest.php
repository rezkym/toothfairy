<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * D-271 (2), T13.8: dua petugas menjalankan aksi massal pada baris yang sama bersamaan. Tiap baris diproses tepat sekali,
 * proses lain melewatinya dengan alasan status (bukan error 500), tanpa nomor antrean ganda.
 */
it('D-271: dua proses aksi massal pada baris yang sama memproses tiap baris sekali dan sisanya dilewati', function (string $kind, AppointmentStatus $initial) {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    $branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $session = AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $appointments = collect(range(1, 6))->map(fn (int $number): Appointment => $initial === AppointmentStatus::PendingApproval
        ? Appointment::factory()->create(['appointment_session_id' => $session->id])
        : Appointment::factory()->registered()->create(['appointment_session_id' => $session->id, 'queue_number' => $number, 'sort_order' => $number]));
    $idList = $appointments->pluck('id')->implode(',');

    $results = Process::pool(function (Pool $pool) use ($kind, $staff, $idList): void {
        foreach (range(1, 2) as $ignored) {
            $pool->path(base_path())->env([
                'APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
            ])->input(now()->toIso8601String())->command([
                PHP_BINARY, base_path('tests/Support/apply-to-selected-appointments.php'), $kind, (string) $staff->id, $idList,
            ]);
        }
    })->start()->wait();

    $processed = 0;
    $skipped = 0;
    foreach ($results as $result) {
        expect($result->exitCode())->toBe(0, $result->errorOutput());
        $output = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        expect($output['database'])->toBe('toothfairy_poli_gigi_testing');
        $processed += $output['processed'];
        $skipped += $output['skipped'];
    }

    $target = $kind === 'approve' ? AppointmentStatus::Registered : AppointmentStatus::NoShow;
    expect($processed)->toBe(6)->and($skipped)->toBe(6)
        ->and($session->appointments()->where('status', $target)->count())->toBe(6)
        ->and($session->appointments()->whereNotNull('queue_number')->distinct()->count('queue_number'))->toBe(6)
        ->and($session->fresh()->queue_version)->toBe(6);
    $this->assertDatabaseCount('appointment_events', 6);
})->with([
    'setujui yang dipilih' => ['approve', AppointmentStatus::PendingApproval],
    'tandai tidak hadir' => ['no-show', AppointmentStatus::Registered],
]);
