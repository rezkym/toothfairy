<?php

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\SessionDelayLimit;
use Carbon\CarbonImmutable;

/*
| Batas menit jadwal mundur = jam praktik hari itu (D-709, D-710; domains/03-schedule-sessions/spec.md §Jam praktik hari itu).
| Rabu 16 Desember 2026 (ISO 3), jam lokal cabang. Sesi hasil jadwal: blok jadwalnya. Sesi manual: sesi pertama sampai sesi terakhir
| dokter itu (semua cabang, bukan Dibatalkan) pada tanggal lokal cabang sesi ini, dipotong jam buka cabang sesi ini; cabang tutup,
| belum diatur, atau potongan kosong = lama sesi itu sendiri.
*/

beforeEach(function () {
    $this->doctor = Doctor::factory()->create();
    $this->branch = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['timezone' => 'Asia/Jakarta']);
    $this->session = function (string $start, string $end, array $attributes = [], ?Branch $branch = null): AppointmentSession {
        $branch ??= $this->branch;

        return AppointmentSession::factory()->create([
            'doctor_id' => $this->doctor->id, 'branch_id' => $branch->id,
            'starts_at' => CarbonImmutable::parse($start, $branch->timezone)->utc(),
            'ends_at' => CarbonImmutable::parse($end, $branch->timezone)->utc(),
            ...$attributes,
        ]);
    };
    $this->schedule = fn (string $start, string $end): PracticeSchedule => PracticeSchedule::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'day_of_week' => 3,
        'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60,
    ]);
    $this->limit = fn (AppointmentSession $session): int => app(SessionDelayLimit::class)->forSession($session);
});

it('domains/03-schedule-sessions/spec.md §Jam praktik hari itu: sesi hasil jadwal 09.00–12.00 dibatasi 180 menit', function () {
    $schedule = ($this->schedule)('09:00:00', '12:00:00');
    $session = ($this->session)('2026-12-16 10:00', '2026-12-16 11:00', ['practice_schedule_id' => $schedule->id]);

    expect(($this->limit)($session))->toBe(180);
});

it('domains/03-schedule-sessions/spec.md §Jam praktik hari itu: dua blok 09.00–12.00 dan 16.00–19.00 masing-masing 180 menit, bukan jumlahnya', function () {
    $morning = ($this->schedule)('09:00:00', '12:00:00');
    $evening = ($this->schedule)('16:00:00', '19:00:00');
    $first = ($this->session)('2026-12-16 09:00', '2026-12-16 10:00', ['practice_schedule_id' => $morning->id]);
    $second = ($this->session)('2026-12-16 16:00', '2026-12-16 17:00', ['practice_schedule_id' => $evening->id]);

    expect(($this->limit)($first))->toBe(180)->and(($this->limit)($second))->toBe(180);
});

it('D-709: sesi manual dibatasi dari mulai sesi pertama sampai selesai sesi terakhir dokter itu hari itu, termasuk di cabang lain', function () {
    $other = Branch::factory()->withOpeningHours('07:00', '21:00')->create(['timezone' => 'Asia/Jakarta']);
    $session = ($this->session)('2026-12-16 10:00', '2026-12-16 11:00');
    ($this->session)('2026-12-16 08:00', '2026-12-16 09:00', [], $other);
    ($this->session)('2026-12-16 13:00', '2026-12-16 14:30');
    ($this->session)('2026-12-17 08:00', '2026-12-17 20:00');
    AppointmentSession::factory()->create([
        'doctor_id' => Doctor::factory(), 'branch_id' => $this->branch->id,
        'starts_at' => CarbonImmutable::parse('2026-12-16 07:00', 'Asia/Jakarta')->utc(), 'ends_at' => CarbonImmutable::parse('2026-12-16 20:00', 'Asia/Jakarta')->utc(),
    ]);

    expect(($this->limit)($session))->toBe(390);
});

it('D-709: sesi Dibatalkan tidak dihitung dalam jam praktik hari itu', function () {
    $session = ($this->session)('2026-12-16 10:00', '2026-12-16 11:00');
    ($this->session)('2026-12-16 08:00', '2026-12-16 09:00', ['state' => SessionState::Cancelled]);
    ($this->session)('2026-12-16 11:00', '2026-12-16 12:00', ['state' => SessionState::Closed]);

    expect(($this->limit)($session))->toBe(120);
});

it('D-709: rentang sesi manual dipotong jam buka cabang sesi ini', function () {
    $session = ($this->session)('2026-12-16 10:00', '2026-12-16 11:00');
    ($this->session)('2026-12-16 06:00', '2026-12-16 07:00');
    ($this->session)('2026-12-16 20:00', '2026-12-16 22:00');

    expect(($this->limit)($session))->toBe(840);

    BranchOpeningException::factory()->create(['branch_id' => $this->branch->id, 'date' => '2026-12-16', 'is_closed' => false, 'opens_at' => '09:30', 'closes_at' => '12:00']);
    expect(($this->limit)($session))->toBe(150);
});

it('D-710: cabang tutup, belum diatur jam bukanya, atau potongan kosong memakai lama sesi itu sendiri', function () {
    $session = ($this->session)('2026-12-16 10:00', '2026-12-16 11:30');
    ($this->session)('2026-12-16 08:00', '2026-12-16 09:00');

    BranchOpeningException::factory()->create(['branch_id' => $this->branch->id, 'date' => '2026-12-16', 'is_closed' => true, 'opens_at' => null, 'closes_at' => null]);
    expect(($this->limit)($session))->toBe(90);

    BranchOpeningException::query()->delete();
    BranchOpeningException::factory()->create(['branch_id' => $this->branch->id, 'date' => '2026-12-16', 'is_closed' => false, 'opens_at' => '17:00', 'closes_at' => '18:00']);
    expect(($this->limit)($session))->toBe(90);

    BranchOpeningException::query()->delete();
    BranchOpeningHour::query()->delete();
    expect(($this->limit)($session))->toBe(90);
});

it('D-709: tanggal lokal cabang WITA dan WIT dipakai, bukan tanggal UTC', function (string $timezone) {
    $branch = Branch::factory()->withOpeningHours('06:00', '22:00')->create(['timezone' => $timezone]);
    $session = ($this->session)('2026-12-16 07:00', '2026-12-16 08:00', [], $branch);
    ($this->session)('2026-12-16 15:00', '2026-12-16 16:00', [], $branch);
    ($this->session)('2026-12-15 20:00', '2026-12-15 21:00', [], $branch);
    ($this->session)('2026-12-17 06:30', '2026-12-17 07:00', [], $branch);

    expect(($this->limit)($session))->toBe(540);
})->with(['WITA' => 'Asia/Makassar', 'WIT' => 'Asia/Jayapura']);
