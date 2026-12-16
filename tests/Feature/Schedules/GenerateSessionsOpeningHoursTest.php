<?php

use App\Actions\Schedules\GenerateSessions;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PK-58, D-503, D-515, D-674, D-680 (domains/03-schedule-sessions/spec.md §Jam buka cabang dan horizon sesi, backend.md §3): generator
 * hanya menerbitkan slot yang berada di dalam jam buka cabang pada tanggal lokal slot, mencatat yang dilewati satu baris per jadwal,
 * dan jumlah query-nya tidak tumbuh dengan jumlah tanggal. Hari ini Senin 21 Desember 2026 pukul 00.30 WIB.
 */
const SKIPPED_BY_OPENING_HOURS = 'Slot jadwal tidak diterbitkan karena berada di luar jam buka cabang.';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 17:30:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 0]); // hanya Senin 21 Desember 2026; kasus lain mengubahnya sendiri
    $this->doctor = Doctor::factory()->create();
    $this->branch = function (string $name = 'Cabang Padang', string $timezone = 'Asia/Jakarta', bool $configured = true): Branch {
        $branch = Branch::factory()->create(['name' => $name, 'address' => 'Jalan Tetap', 'timezone' => $timezone]);
        DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        if ($configured) {
            foreach ([1, 2, 3, 4, 5] as $day) {
                BranchOpeningHour::factory()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => '08:00', 'closes_at' => '16:00']);
            }
        }

        return $branch;
    };
    $this->schedule = fn (Branch $branch, array $changes = []): PracticeSchedule => PracticeSchedule::factory()->create(array_replace([
        'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1,
        'start_time' => '07:00:00', 'end_time' => '10:00:00', 'session_duration_minutes' => 60,
    ], $changes));
    $this->starts = fn (PracticeSchedule $schedule): array => AppointmentSession::query()->where('practice_schedule_id', $schedule->id)->orderBy('starts_at')
        ->get()->map(fn (AppointmentSession $session): string => $session->starts_at->format('m-d H:i'))->all();
    Log::spy();
});

it('PK-58, D-503: slot sebelum jam buka tidak terbit dan dicatat satu baris, slot di dalam jam buka terbit', function () {
    $schedule = ($this->schedule)(($this->branch)());

    $this->artisan('app:generate-sessions')->expectsOutput('Sesi baru yang diterbitkan: 2.')->assertSuccessful();

    expect(($this->starts)($schedule))->toBe(['12-21 01:00', '12-21 02:00']); // 08.00 dan 09.00 WIB
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context === [
            'practice_schedule_id' => $schedule->id, 'doctor_id' => $this->doctor->id, 'branch_id' => $schedule->branch_id,
            'skipped_slots' => 1, 'first_date' => '2026-12-21', 'reasons' => ['outside' => 1],
        ]);
});

it('PK-58, D-503: slot yang seluruhnya di dalam jam buka tidak menghasilkan catatan dilewati', function () {
    $schedule = ($this->schedule)(($this->branch)(), ['start_time' => '08:00:00', 'end_time' => '16:00:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(8)->and(($this->starts)($schedule))->toHaveCount(8);
    Log::shouldNotHaveReceived('warning');
});

it('PK-58, D-503: slot yang berakhir lewat jam tutup tidak terbit, tepat sampai jam tutup terbit', function () {
    $schedule = ($this->schedule)(($this->branch)(), ['start_time' => '14:00:00', 'end_time' => '17:00:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(2)->and(($this->starts)($schedule))->toBe(['12-21 07:00', '12-21 08:00']); // 14.00 dan 15.00 WIB
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['skipped_slots'] === 1 && $context['reasons'] === ['outside' => 1]);
});

it('PK-58, D-515, D-674: tanggal pengecualian tutup tidak menerbitkan slot dan dicatat, jadwal mingguannya tetap sah', function () {
    $schedule = ($this->schedule)(($this->branch)(), ['start_time' => '08:00:00', 'end_time' => '10:00:00']);
    BranchOpeningException::factory()->create(['branch_id' => $schedule->branch_id, 'date' => '2026-12-21']);

    expect(app(GenerateSessions::class)->handle())->toBe(0)->and(($this->starts)($schedule))->toBe([]);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['skipped_slots'] === 2 && $context['first_date'] === '2026-12-21' && $context['reasons'] === ['closed' => 2]);
});

it('PK-58, D-503: hari tanpa baris jam buka tidak menerbitkan slot dan dicatat sebagai tutup', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 17:30:00', 'UTC')); // Sabtu 26 Desember 00.30 WIB; cabang tutup hari Sabtu
    $schedule = ($this->schedule)(($this->branch)(), ['day_of_week' => 6, 'start_time' => '08:00:00', 'end_time' => '09:00:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(0)->and(($this->starts)($schedule))->toBe([]);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['reasons'] === ['closed' => 1] && $context['first_date'] === '2026-12-26');
});

it('PK-58, D-503: jam buka pengecualian tanggal itu yang dipakai: buka lebih lama menerbitkan semua slot, buka lebih singkat membatasinya', function (string $opens, string $closes, array $starts, ?int $skipped) {
    $schedule = ($this->schedule)(($this->branch)()); // Senin 07.00–10.00, jam buka mingguan 08.00–16.00
    BranchOpeningException::factory()->open($opens, $closes)->create(['branch_id' => $schedule->branch_id, 'date' => '2026-12-21']);

    expect(app(GenerateSessions::class)->handle())->toBe(count($starts))->and(($this->starts)($schedule))->toBe($starts);
    if ($skipped === null) {
        Log::shouldNotHaveReceived('warning');

        return;
    }
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['skipped_slots'] === $skipped && $context['reasons'] === ['outside' => $skipped]);
})->with([
    'buka lebih lama (06.00–12.00)' => ['06:00', '12:00', ['12-21 00:00', '12-21 01:00', '12-21 02:00'], null],
    'buka lebih singkat (09.00–10.00)' => ['09:00', '10:00', ['12-21 02:00'], 2],
]);

it('PK-58, D-515: cabang "belum diatur" tidak menerbitkan apa pun walau punya pengecualian buka, dan dicatat', function () {
    $branch = ($this->branch)('Cabang Bukittinggi', 'Asia/Jakarta', false);
    BranchOpeningException::factory()->open('06:00', '20:00')->create(['branch_id' => $branch->id, 'date' => '2026-12-21']);
    $schedule = ($this->schedule)($branch);

    expect(app(GenerateSessions::class)->handle())->toBe(0)->and(AppointmentSession::query()->count())->toBe(0);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['practice_schedule_id'] === $schedule->id && $context['skipped_slots'] === 3 && $context['reasons'] === ['not_configured' => 3]);
});

it('PK-58, D-503: satu baris catatan per jadwal bila slot dilewati karena beberapa keadaan sekaligus', function () {
    config(['clinic.booking_horizon_months' => 1]); // Senin 21 dan 28 Desember, 4, 11, 18 Januari
    $schedule = ($this->schedule)(($this->branch)());
    BranchOpeningException::factory()->create(['branch_id' => $schedule->branch_id, 'date' => '2026-12-28']);
    $other = ($this->schedule)(($this->branch)('Cabang Bukittinggi', 'Asia/Jakarta', false));

    app(GenerateSessions::class)->handle();

    Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message): bool => $message === SKIPPED_BY_OPENING_HOURS);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['practice_schedule_id'] === $schedule->id && $context['first_date'] === '2026-12-21'
        && $context['skipped_slots'] === 7 && $context['reasons'] == ['outside' => 4, 'closed' => 3]); // 4 Senin × slot 07.00; 28 Desember × 3 slot
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === SKIPPED_BY_OPENING_HOURS
        && $context['practice_schedule_id'] === $other->id && $context['skipped_slots'] === 15 && $context['reasons'] === ['not_configured' => 15]);
});

it('PK-58, D-503, D-98: jam buka dibandingkan dalam jam lokal cabang di WIB, WITA, dan WIT', function (string $timezone, string $firstStartUtc) {
    // 21 Desember 00.30 WIB = 01.30 WITA = 02.30 WIT: tiga zona sama-sama masih Senin sebelum jam buka.
    $branch = ($this->branch)('Cabang '.$timezone, $timezone);
    $schedule = ($this->schedule)($branch);

    expect(app(GenerateSessions::class)->handle())->toBe(2);
    expect(($this->starts)($schedule)[0])->toBe($firstStartUtc);
})->with([
    'WIB' => ['Asia/Jakarta', '12-21 01:00'],
    'WITA' => ['Asia/Makassar', '12-21 00:00'],
    'WIT' => ['Asia/Jayapura', '12-20 23:00'],
]);

it('PK-58, D-503: jadwal yang seluruh slotnya di luar jam buka tidak menerbitkan apa pun dan dokter lain tetap diproses', function () {
    $branch = ($this->branch)();
    $outside = ($this->schedule)($branch, ['start_time' => '17:00:00', 'end_time' => '19:00:00']);
    $otherDoctor = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $branch->id]);
    $inside = PracticeSchedule::factory()->create([
        'doctor_id' => $otherDoctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'session_duration_minutes' => 60,
    ]);

    expect(app(GenerateSessions::class)->handle())->toBe(1)->and(($this->starts)($outside))->toBe([])->and(($this->starts)($inside))->toHaveCount(1);
});

it('PK-58, D-680: jumlah query penerbitan tetap walau masa terbit dan jumlah tanggal bertambah', function () {
    $branch = ($this->branch)();
    ($this->schedule)($branch, ['start_time' => '07:00:00', 'end_time' => '10:00:00']);
    foreach (['2026-12-28', '2027-01-04'] as $date) {
        BranchOpeningException::factory()->create(['branch_id' => $branch->id, 'date' => $date]);
    }
    BranchOpeningException::factory()->open('06:00', '20:00')->create(['branch_id' => $branch->id, 'date' => '2027-01-11']);
    $count = function (int $months): int {
        config(['clinic.booking_horizon_months' => $months]);
        AppointmentSession::query()->delete();
        DB::flushQueryLog();
        app(GenerateSessions::class)->handle();

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    $count(1); // pemanasan: cache izin dan koneksi

    expect($count(6))->toBe($count(1));
});

it('PK-58, D-680: dokter diproses dalam satu transaksi dengan kunci dokter lalu kunci bersama cabang sebelum jadwal dibaca', function () {
    ($this->schedule)(($this->branch)());
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function ($query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    app(GenerateSessions::class)->handle();

    expect($reads[0])->toContain('`doctors`')->toContain('for update')
        ->and($reads[1])->toContain('`branches`')->toContain('lock in share mode');
});
