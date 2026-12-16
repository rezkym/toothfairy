<?php

use App\Actions\Schedules\GenerateSessions;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PK-22, SCHED-10, D-489, D-642 (domains/03-schedule-sessions/spec.md §4, backend.md §3): generator melewati slot yang beririsan dengan
 * sesi tersimpan yang tidak Dibatalkan, mencatatnya satu baris per jadwal, dan tetap menerbitkan yang lain. Senin 2036-11-10 07.00 WIB.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 00:00:00', 'UTC'));
    config(['clinic.booking_horizon_months' => 0]);
    $this->doctor = Doctor::factory()->create();
    $this->schedule = function (array $changes = [], string $timezone = 'Asia/Jakarta'): PracticeSchedule {
        $branch = Branch::factory()->withOpeningHours()->create(['timezone' => $timezone]);
        $schedule = PracticeSchedule::factory()->create(array_replace([
            'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'day_of_week' => 1,
            'start_time' => '08:00:00', 'end_time' => '12:00:00', 'session_duration_minutes' => 60,
        ], $changes));
        DoctorBranch::factory()->create(['doctor_id' => $schedule->doctor_id, 'branch_id' => $branch->id]);

        return $schedule;
    };
    $this->manual = fn (string $startsAt, string $endsAt, SessionState $state = SessionState::Open): AppointmentSession => AppointmentSession::factory()
        ->create(['doctor_id' => $this->doctor->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'state' => $state]);
    $this->starts = fn (PracticeSchedule $schedule): array => AppointmentSession::query()->where('practice_schedule_id', $schedule->id)->orderBy('starts_at')
        ->get()->map(fn (AppointmentSession $session): string => $session->starts_at->format('m-d H:i'))->all();
    $this->context = fn (PracticeSchedule $schedule, int $count, string $date = '2036-11-10'): array => [
        'practice_schedule_id' => $schedule->id, 'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
        'skipped_slots' => $count, 'first_date' => $date,
    ];
    Log::spy();
});

it('PK-22, D-642: slot yang beririsan dengan sesi manual dilewati dan dicatat sekali, slot lain tetap terbit', function (SessionState $state) {
    $schedule = ($this->schedule)();
    ($this->manual)('2036-11-10 02:30:00', '2036-11-10 03:30:00', $state); // 09.30-10.30 WIB

    $this->artisan('app:generate-sessions')->expectsOutput('Sesi baru yang diterbitkan: 2.')->assertSuccessful();

    expect(($this->starts)($schedule))->toBe(['11-10 01:00', '11-10 04:00']);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ($this->context)($schedule, 2));
})->with([SessionState::Open, SessionState::Closed]);

it('PK-22, D-642: sesi Dibatalkan dan sesi yang tepat bersambung tidak membuat slot dilewati', function () {
    $schedule = ($this->schedule)();
    ($this->manual)('2036-11-10 02:30:00', '2036-11-10 03:30:00', SessionState::Cancelled);
    ($this->manual)('2036-11-10 00:30:00', '2036-11-10 01:00:00');
    ($this->manual)('2036-11-10 05:00:00', '2036-11-10 06:00:00');

    expect(app(GenerateSessions::class)->handle())->toBe(4)->and(($this->starts)($schedule))->toHaveCount(4);
    Log::shouldNotHaveReceived('warning');
});

it('PK-22, D-642: dua jadwal dokter yang beririsan dimenangkan id terkecil walau jam mulai slotnya berbeda dan zonanya lain', function () {
    $first = ($this->schedule)();
    $second = ($this->schedule)(['start_time' => '12:30:00', 'end_time' => '14:30:00'], 'Asia/Makassar'); // 11.30-13.30 WIB

    expect(app(GenerateSessions::class)->handle())->toBe(5)
        ->and(($this->starts)($first))->toHaveCount(4)
        ->and(($this->starts)($second))->toBe(['11-10 05:30']);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ($this->context)($second, 1));
});

it('PK-22, D-642: pengulangan tidak mencatat slot yang sudah terbit sebagai dilewati', function () {
    ($this->schedule)();

    expect(app(GenerateSessions::class)->handle())->toBe(4)->and(app(GenerateSessions::class)->handle())->toBe(0);
    Log::shouldNotHaveReceived('warning');
});

it('PK-22, D-642: perubahan lama sesi 60 ke 90 menit belum terlihat di tanggal yang sesinya sudah terbit, hanya di tanggal baru', function () {
    $schedule = ($this->schedule)(['end_time' => '11:00:00']);
    expect(app(GenerateSessions::class)->handle())->toBe(3);
    $before = AppointmentSession::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $schedule->update(['session_duration_minutes' => 90]);
    config(['clinic.booking_horizon_months' => 1]); // Senin 17, 24 November, 1 dan 8 Desember ikut terbit.

    expect(app(GenerateSessions::class)->handle())->toBe(8)
        ->and(AppointmentSession::query()->orderBy('id')->limit(3)->get()->map->getRawOriginal()->all())->toBe($before)
        ->and(array_slice(($this->starts)($schedule), 0, 5))->toBe(['11-10 01:00', '11-10 02:00', '11-10 03:00', '11-17 01:00', '11-17 02:30']);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ($this->context)($schedule, 2));
});

it('PK-22, D-642: sesi dokter lain tidak membuat slot dilewati', function () {
    ($this->schedule)();
    AppointmentSession::factory()->create(['starts_at' => '2036-11-10 01:30:00', 'ends_at' => '2036-11-10 04:30:00']);

    expect(app(GenerateSessions::class)->handle())->toBe(4);
    Log::shouldNotHaveReceived('warning');
});

it('PK-22, D-100: generator memakai satu transaksi per dokter yang dimulai dengan kunci dokter itu, lalu membaca jadwal dan sesi', function () {
    ($this->schedule)();
    ($this->schedule)(['doctor_id' => Doctor::factory()->create()->id]);
    $reads = [];
    $level = DB::transactionLevel();
    DB::listen(function (QueryExecuted $query) use (&$reads, $level): void {
        if (DB::transactionLevel() > $level && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = strtolower($query->sql);
        }
    });

    expect(app(GenerateSessions::class)->handle())->toBe(8);

    $locks = array_keys(array_filter($reads, fn (string $sql): bool => str_contains($sql, 'for update')));
    expect($locks)->toHaveCount(2)->and($locks[0])->toBe(0)->and($reads[0])->toContain('`doctors`');
    foreach ([array_slice($reads, 0, $locks[1]), array_slice($reads, $locks[1])] as $transaction) {
        expect(implode("\n", array_slice($transaction, 1)))->toContain('from `practice_schedules`')->toContain('from `appointment_sessions`');
    }
});
