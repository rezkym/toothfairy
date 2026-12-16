<?php

use App\Actions\Queue\CallNextAppointment;
use App\Actions\Queue\CompleteAppointment;
use App\Actions\Queue\StartAppointmentService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PK-34, D-496, D-509, D-638 (domains/05-queue/spec.md §Satu pemeriksaan aktif per dokter dan per pasien, backend.md §3 dan §7):
 * Panggil dan Panggil berikutnya ditolak bila dokter yang sama masih punya pasien Sedang Diperiksa di sesi lain mana pun, atau bila
 * pasien yang dipanggil sedang diperiksa di sesi lain di cabang mana pun. Status pasien tertinggal tidak pernah diubah otomatis;
 * Selesai tidak dibatasi hari sesi. Sekarang Senin 10 November 2036 08.10 WIB; sesi sasaran 08.00–09.00 WIB di Padang (Asia/Jakarta).
 */
const DOCTOR_ELSEWHERE_SUFFIX = 'masih Sedang Diperiksa. Tandai Selesai dulu sebelum memanggil pasien berikutnya.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:10:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['name' => 'Padang', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);

    $this->makeSession = function (string $startsAt, string $endsAt, ?Branch $branch = null, ?int $doctorId = null): AppointmentSession {
        $branch ??= $this->branch;
        $doctorId ??= $this->doctor->id;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctorId, 'branch_id' => $branch->id]);

        return AppointmentSession::factory()->create([
            'doctor_id' => $doctorId, 'branch_id' => $branch->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
        ]);
    };
    $this->makeAppointment = function (AppointmentSession $session, AppointmentStatus $status, int $number, string $name = 'Siti Rahma', ?Patient $patient = null): Appointment {
        $appointment = Appointment::factory()->registered()->for($patient ?? Patient::factory()->state(['name' => $name]))->create([
            'appointment_session_id' => $session->id, 'status' => $status, 'queue_number' => $number, 'sort_order' => $number,
        ]);
        if (in_array($status, [AppointmentStatus::InService, AppointmentStatus::Completed], true)) {
            Visit::factory()->create([
                'appointment_id' => $appointment->id, 'started_at' => now(),
                'finished_at' => $status === AppointmentStatus::Completed ? now() : null,
            ]);
        }
        if ($status === AppointmentStatus::InService) {
            $session->update(['current_appointment_id' => $appointment->id]);
        }

        return $appointment;
    };
    $this->target = ($this->makeSession)('2036-11-10 01:00:00', '2036-11-10 02:00:00');
    $this->siti = ($this->makeAppointment)($this->target, AppointmentStatus::Waiting, 5);
    $this->snapshot = fn (): array => [
        'appointments' => Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all(),
        'sessions' => AppointmentSession::query()->orderBy('id')->pluck('queue_version', 'id')->all(),
        'visits' => Visit::query()->count(), 'events' => DB::table('appointment_events')->count(),
    ];
});

dataset('sesi lain dokter yang sama', [
    'hari yang sama' => ['2036-11-10 05:00:00', '2036-11-10 06:00:00', 'Padang', 'Asia/Jakarta', 'Senin, 10 November 2036 12.00–13.00 WIB'],
    'hari sebelumnya' => ['2036-11-09 01:00:00', '2036-11-09 02:00:00', 'Padang', 'Asia/Jakarta', 'Minggu, 9 November 2036 08.00–09.00 WIB'],
    'cabang lain dokter itu' => ['2036-11-10 05:00:00', '2036-11-10 06:00:00', 'Jayapura', 'Asia/Jayapura', 'Senin, 10 November 2036 14.00–15.00 WIT'],
]);

it('D-496, D-638: Panggil ditolak bila dokter yang sama masih punya pasien Sedang Diperiksa di sesi lain; pesan menyebut pasien dan sesi', function (string $startsAt, string $endsAt, string $branchName, string $timezone, string $when) {
    $branch = $branchName === 'Padang' ? $this->branch : Branch::factory()->create(['name' => $branchName, 'timezone' => $timezone]);
    $other = ($this->makeSession)($startsAt, $endsAt, $branch);
    $left = ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');
    $before = ($this->snapshot)();

    try {
        app(StartAppointmentService::class)->handle($this->siti, $this->staff);
        $this->fail('Panggil harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ["Budi Santoso (nomor 3) di sesi {$when} ".DOCTOR_ELSEWHERE_SUFFIX]]);
    }

    expect(($this->snapshot)())->toBe($before)
        ->and($left->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($this->siti->refresh()->status)->toBe(AppointmentStatus::Waiting);
})->with('sesi lain dokter yang sama');

it('D-496, D-638: Panggil berikutnya ikut aturan per dokter dan tidak mengubah apa pun saat ditolak', function () {
    $other = ($this->makeSession)('2036-11-09 01:00:00', '2036-11-09 02:00:00');
    ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');
    $before = ($this->snapshot)();

    try {
        app(CallNextAppointment::class)->handle($this->target, $this->staff);
        $this->fail('Panggil berikutnya harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ['Budi Santoso (nomor 3) di sesi Minggu, 9 November 2036 08.00–09.00 WIB '.DOCTOR_ELSEWHERE_SUFFIX]]);
    }

    expect(($this->snapshot)())->toBe($before);
});

it('D-496, D-638: pasien lain Sedang Diperiksa di sesi sama tetap memakai pesan lama; pesan lama didahulukan atas pesan lintas sesi', function () {
    ($this->makeAppointment)($this->target, AppointmentStatus::InService, 4, 'Dewi Lestari');
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00');
    ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');

    expect(fn () => app(StartAppointmentService::class)->handle($this->siti, $this->staff))
        ->toThrow(ValidationException::class, 'Pasien nomor 4 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.');
});

it('D-496, D-638: diterima bila pasien di sesi lain sudah Selesai, Tidak Hadir, atau hanya menunggu', function (AppointmentStatus $status) {
    $other = ($this->makeSession)('2036-11-09 01:00:00', '2036-11-09 02:00:00');
    ($this->makeAppointment)($other, $status, 3, 'Budi Santoso');

    $called = app(StartAppointmentService::class)->handle($this->siti, $this->staff);

    expect($called->status)->toBe(AppointmentStatus::InService);
})->with([AppointmentStatus::Completed, AppointmentStatus::NoShow, AppointmentStatus::Waiting]);

it('D-496, D-638: dokter berbeda dengan pasien Sedang Diperiksa tidak menghalangi Panggil', function () {
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', null, $otherDoctor->id);
    ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');

    $called = app(StartAppointmentService::class)->handle($this->siti, $this->staff);

    expect($called->status)->toBe(AppointmentStatus::InService)
        ->and($this->target->refresh()->current_appointment_id)->toBe($this->siti->id);
});

it('D-496, D-638: Selesai pasien tertinggal sesudah hari sesinya tetap diterima, lalu Panggil lolos', function () {
    $other = ($this->makeSession)('2036-11-09 01:00:00', '2036-11-09 02:00:00');
    $left = ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');

    $completed = app(CompleteAppointment::class)->handle($left, $this->staff);
    $called = app(StartAppointmentService::class)->handle($this->siti, $this->staff);

    expect($completed->status)->toBe(AppointmentStatus::Completed)
        ->and($called->status)->toBe(AppointmentStatus::InService)
        ->and($other->refresh()->current_appointment_id)->toBeNull();
});

dataset('sesi pasien yang sama', [
    'dokter dan cabang lain' => ['Bukittinggi', 'Asia/Jakarta'],
    'cabang lain zona lain' => ['Cabang Utama', 'Asia/Jayapura'],
]);

it('D-509, D-638: Panggil ditolak bila pasien yang dipanggil sedang diperiksa di sesi lain; pesan menyebut cabangnya', function (string $branchName, string $timezone) {
    $otherBranch = Branch::factory()->create(['name' => $branchName, 'timezone' => $timezone]);
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', $otherBranch, $otherDoctor->id);
    $left = ($this->makeAppointment)($other, AppointmentStatus::InService, 2, 'Siti Rahma', $this->siti->patient);
    $before = ($this->snapshot)();

    try {
        app(StartAppointmentService::class)->handle($this->siti, $this->staff);
        $this->fail('Panggil harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ["Siti Rahma sedang diperiksa di {$branchName}. Tunggu sampai pemeriksaan itu selesai."]]);
    }

    expect(($this->snapshot)())->toBe($before)->and($left->refresh()->status)->toBe(AppointmentStatus::InService);
})->with('sesi pasien yang sama');

it('D-509, D-638: Panggil berikutnya ikut aturan per pasien', function () {
    $otherBranch = Branch::factory()->create(['name' => 'Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', $otherBranch, $otherDoctor->id);
    ($this->makeAppointment)($other, AppointmentStatus::InService, 2, 'Siti Rahma', $this->siti->patient);
    $before = ($this->snapshot)();

    try {
        app(CallNextAppointment::class)->handle($this->target, $this->staff);
        $this->fail('Panggil berikutnya harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ['Siti Rahma sedang diperiksa di Bukittinggi. Tunggu sampai pemeriksaan itu selesai.']]);
    }

    expect(($this->snapshot)())->toBe($before);
});

it('D-638: aturan per dokter didahulukan atas aturan per pasien', function () {
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00');
    ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');
    $otherBranch = Branch::factory()->create(['name' => 'Bukittinggi']);
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $third = ($this->makeSession)('2036-11-10 07:00:00', '2036-11-10 08:00:00', $otherBranch, $otherDoctor->id);
    ($this->makeAppointment)($third, AppointmentStatus::InService, 1, 'Siti Rahma', $this->siti->patient);

    expect(fn () => app(StartAppointmentService::class)->handle($this->siti, $this->staff))
        ->toThrow(ValidationException::class, 'Budi Santoso (nomor 3)');
});

it('D-638 (c): Panggil berikutnya mengunci dokter lalu sesi lalu pasien sebelum membaca appointments dalam transaksi', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    app(CallNextAppointment::class)->handle($this->target, $this->staff);

    $inTransaction = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'for update')));
    expect($inTransaction[0])->toContain('from `doctors`')
        ->and($inTransaction[1])->toContain('from `appointment_sessions`')
        ->and($inTransaction[2])->toContain('from `patients`');
});

it('D-638 (c): kandidat berubah di antara bacaan awal dan kunci; yang terpanggil pilihan baru tanpa galat', function () {
    $first = $this->siti;
    $second = ($this->makeAppointment)($this->target, AppointmentStatus::Waiting, 6, 'Dewi Lestari');
    $level = DB::transactionLevel();
    $moved = false;
    DB::listen(function (QueryExecuted $query) use (&$moved, $level, $first): void {
        // Bacaan kandidat di luar transaksi aksi: sesudahnya, kandidat dipindah ke belakang oleh petugas lain.
        if (! $moved && DB::transactionLevel() === $level && str_contains($query->sql, 'from `appointments`')) {
            $moved = true;
            DB::table('appointments')->where('id', $first->id)->update(['sort_order' => 99]);
        }
    });

    $called = app(CallNextAppointment::class)->handle($this->target, $this->staff);

    expect($moved)->toBeTrue()
        ->and($called->id)->toBe($second->id)->and($called->status)->toBe(AppointmentStatus::InService)
        ->and($first->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($this->target->refresh()->current_appointment_id)->toBe($second->id)
        ->and($this->target->queue_version)->toBe(1);
});

it('D-638: HTTP Panggil ditolak 422 kunci status bila dokter masih punya pasien Sedang Diperiksa di sesi lain', function () {
    $other = ($this->makeSession)('2036-11-09 01:00:00', '2036-11-09 02:00:00');
    ($this->makeAppointment)($other, AppointmentStatus::InService, 3, 'Budi Santoso');

    $this->actingAs($this->staff)->postJson(route('staff.appointments.call', $this->siti))->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Budi Santoso (nomor 3) di sesi Minggu, 9 November 2036 08.00–09.00 WIB '.DOCTOR_ELSEWHERE_SUFFIX]);
    expect($this->siti->refresh()->status)->toBe(AppointmentStatus::Waiting);
});

it('D-638: HTTP Panggil berikutnya ditolak 422 kunci status bila pasien sedang diperiksa di sesi lain', function () {
    $otherBranch = Branch::factory()->create(['name' => 'Bukittinggi', 'timezone' => 'Asia/Jakarta']);
    $otherDoctor = User::factory()->doctor()->create()->doctor()->sole();
    $other = ($this->makeSession)('2036-11-10 05:00:00', '2036-11-10 06:00:00', $otherBranch, $otherDoctor->id);
    ($this->makeAppointment)($other, AppointmentStatus::InService, 2, 'Siti Rahma', $this->siti->patient);

    $this->actingAs($this->staff)->postJson(route('staff.queue.call-next', $this->target))->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'Siti Rahma sedang diperiksa di Bukittinggi. Tunggu sampai pemeriksaan itu selesai.']);
    expect($this->siti->refresh()->status)->toBe(AppointmentStatus::Waiting);
});
