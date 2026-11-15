<?php

namespace Database\Seeders;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Alat uji visual [D-233], bukan fitur aplikasi: jadwal dan sesi untuk setiap dokter aktif dengan jam dekat
 * jam sekarang (zona cabang), ditambah jadwal penuh 08:00–16:00 untuk 6 hari berikutnya [D-235]. Dijalankan manual dan tidak dipanggil DatabaseSeeder. Hanya local/testing [D-206].
 */
class NearNowScheduleSeeder extends Seeder
{
    private const SESSION_COUNT = 4;

    private const SESSION_MINUTES = 30;

    private const CAPACITY = 5;

    /** D-235: hari ini ditambah enam hari berikutnya; hari ke-7 memakai hari ISO yang sama dengan hari ini. */
    private const WEEK_DAYS_AHEAD = 6;

    private const FULL_DAY_START = '08:00';

    private const FULL_DAY_END = '16:00';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Seeder uji jadwal hanya berjalan di local/testing; tidak ada yang diubah.');

            return;
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped): void {
            foreach (Doctor::query()->orderBy('id')->get() as $doctor) {
                $count = $this->seedDoctor($doctor);
                if ($count === null) {
                    $skipped++;
                } else {
                    $created += $count;
                }
            }
        });

        $this->command?->info("Sesi dibuat: {$created}; dokter dilewati: {$skipped}.");
    }

    /** @return int|null Jumlah sesi baru (hari ini + minggu); null bila dokter tidak diproses sama sekali. */
    private function seedDoctor(Doctor $doctor): ?int
    {
        if (! $doctor->is_active) {
            return $this->skip($doctor, 'dokter nonaktif.');
        }

        // D-229: pasangan yang sengaja dilepas atau cabang nonaktif tidak diaktifkan ulang; hanya dokter tanpa pasangan sama sekali yang dihubungkan.
        $pairs = DoctorBranch::query()->with('branch')->where('doctor_id', $doctor->id)->orderBy('id')->get();
        $pair = $pairs->first(fn (DoctorBranch $pair): bool => $pair->is_active && $pair->branch->is_active);
        $branch = $pair !== null ? $pair->branch : ($pairs->isEmpty() ? $this->pilotBranch() : null);
        if ($branch === null) {
            return $this->skip($doctor, $pairs->isEmpty()
                ? 'belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'
                : 'cabang praktiknya sudah dilepas atau cabangnya nonaktif.');
        }

        $nowLocal = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $branch->timezone);
        // Seperti GenerateSessions: tanggal pengecualian dokter di cabang itu tidak diberi sesi; D-235: dilewati per tanggal.
        $exceptionDates = ScheduleException::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->get()
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();

        $today = $this->plan($doctor, $nowLocal, $this->slots($nowLocal), $exceptionDates);
        $week = [];
        for ($ahead = 1; $ahead <= self::WEEK_DAYS_AHEAD; $ahead++) {
            $date = $nowLocal->startOfDay()->addDays($ahead);
            $week[$date->toDateString()] = $this->plan($doctor, $date, $this->fullDaySlots($date), $exceptionDates);
        }

        $plans = array_filter([$today, ...$week], fn (array $plan): bool => $plan['free'] !== []);
        if ($pairs->isEmpty() && $plans !== []) {
            DoctorBranch::query()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
            $this->command?->info("{$doctor->display_name}: dihubungkan ke cabang pilot {$branch->name}.");
        }

        foreach ($plans as $plan) {
            $this->createSessions($doctor, $branch, $plan['slots'], $plan['free']);
        }

        $this->reportToday($doctor, $branch, $today);
        $this->reportWeek($doctor, $branch, $nowLocal->startOfDay(), $week);

        return array_sum(array_map(fn (array $plan): int => count($plan['free']), $plans));
    }

    /**
     * Rencana satu tanggal: slot, slot bebas, dan alasan bila tidak ada slot bebas (null bila ada).
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $slots
     * @param  array<int, string>  $exceptionDates
     * @return array{date: CarbonImmutable, slots: list<array{CarbonImmutable, CarbonImmutable}>, free: list<array{CarbonImmutable, CarbonImmutable}>, reason: string|null}
     */
    private function plan(Doctor $doctor, CarbonImmutable $date, array $slots, array $exceptionDates): array
    {
        $isException = in_array($date->toDateString(), $exceptionDates, true);
        $slots = $isException ? [] : $slots;
        $free = array_values(array_filter($slots, fn (array $slot): bool => ! $this->isTaken($doctor, $slot[0], $slot[1])));
        $reason = match (true) {
            $isException => 'ada pengecualian jadwal',
            $slots === [] => 'terlalu dekat tengah malam',
            $free === [] => 'semua slot sudah terisi sesi lain',
            default => null,
        };

        return ['date' => $date, 'slots' => $slots, 'free' => $free, 'reason' => $reason];
    }

    /**
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $slots
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $freeSlots
     */
    private function createSessions(Doctor $doctor, Branch $branch, array $slots, array $freeSlots): void
    {
        $schedule = $this->schedule($doctor, $branch, $slots);
        foreach ($freeSlots as [$start, $end]) {
            AppointmentSession::query()->create([
                'doctor_id' => $doctor->id,
                'branch_id' => $branch->id,
                'practice_schedule_id' => $schedule->id,
                'starts_at' => ClinicClock::toUtc($start),
                'ends_at' => ClinicClock::toUtc($end),
                'capacity' => self::CAPACITY,
                'state' => SessionState::Open,
                'queue_version' => 0,
                'current_appointment_id' => null,
            ]);
        }
    }

    /** @param array{date: CarbonImmutable, slots: list<array{CarbonImmutable, CarbonImmutable}>, free: list<array{CarbonImmutable, CarbonImmutable}>, reason: string|null} $plan */
    private function reportToday(Doctor $doctor, Branch $branch, array $plan): void
    {
        if ($plan['free'] === []) {
            $this->command?->warn("{$doctor->display_name} — {$branch->name}: hari ini dilewati: {$plan['reason']}.");

            return;
        }

        $first = $plan['free'][0][0];
        $last = $plan['free'][count($plan['free']) - 1][1];
        $this->command?->info(sprintf('%s — %s: %d sesi baru (%s–%s %s).', $doctor->display_name, $branch->name,
            count($plan['free']), $first->format('H:i'), $last->format('H:i'), $first->format('T')).$this->skippedSlotsNote($plan['slots'], $plan['free']));
    }

    /** @param array<string, array{date: CarbonImmutable, slots: list<array{CarbonImmutable, CarbonImmutable}>, free: list<array{CarbonImmutable, CarbonImmutable}>, reason: string|null}> $week */
    private function reportWeek(Doctor $doctor, Branch $branch, CarbonImmutable $today, array $week): void
    {
        $slots = array_merge(...array_column($week, 'slots'));
        $free = array_merge(...array_column($week, 'free'));
        $this->command?->info(sprintf('%s — %s: %d sesi baru %s–%s (%s–%s %s).', $doctor->display_name, $branch->name, count($free),
            $today->addDay()->format('d/m'), $today->addDays(self::WEEK_DAYS_AHEAD)->format('d/m'),
            self::FULL_DAY_START, self::FULL_DAY_END, $today->format('T')).$this->skippedSlotsNote($slots, $free));

        $skipped = array_filter($week, fn (array $plan): bool => $plan['reason'] !== null);
        if ($skipped !== []) {
            $this->command?->warn("{$doctor->display_name} — tanggal dilewati: ".implode(', ', array_map(
                fn (array $plan): string => "{$plan['date']->format('d/m')} ({$plan['reason']})", $skipped)).'.');
        }
    }

    /**
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $slots
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $free
     */
    private function skippedSlotsNote(array $slots, array $free): string
    {
        $skipped = count($slots) - count($free);

        return $skipped > 0 ? " {$skipped} slot dilewati karena sudah ada sesi." : '';
    }

    private function skip(Doctor $doctor, string $reason): null
    {
        $this->command?->warn("{$doctor->display_name} dilewati: {$reason}");

        return null;
    }

    private function pilotBranch(): ?Branch
    {
        return Branch::query()->where('name', config('clinic.pilot_branch_name'))->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * Slot 30 menit mulai dari jam lokal sekarang dibulatkan ke bawah; slot yang berakhir di luar tanggal hari ini
     * (termasuk tepat 00:00 besok) dibuang beserta slot sesudahnya.
     *
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function slots(CarbonImmutable $nowLocal): array
    {
        $first = $nowLocal->setTime($nowLocal->hour, intdiv($nowLocal->minute, self::SESSION_MINUTES) * self::SESSION_MINUTES);
        $slots = [];

        for ($index = 0; $index < self::SESSION_COUNT; $index++) {
            $start = $first->addMinutes(self::SESSION_MINUTES * $index);
            $end = $start->addMinutes(self::SESSION_MINUTES);
            if ($end->toDateString() !== $first->toDateString()) {
                break;
            }

            $slots[] = [$start, $end];
        }

        return $slots;
    }

    /**
     * Slot 30 menit jadwal penuh satu tanggal: FULL_DAY_START sampai FULL_DAY_END (D-235).
     *
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    private function fullDaySlots(CarbonImmutable $date): array
    {
        $dayEnd = $date->setTimeFromTimeString(self::FULL_DAY_END);
        $slots = [];

        for ($start = $date->setTimeFromTimeString(self::FULL_DAY_START); $start->addMinutes(self::SESSION_MINUTES)->lessThanOrEqualTo($dayEnd); $start = $start->addMinutes(self::SESSION_MINUTES)) {
            $slots[] = [$start, $start->addMinutes(self::SESSION_MINUTES)];
        }

        return $slots;
    }

    /** Bentrok setengah terbuka dengan sesi dokter yang sama, cabang dan status apa pun [D-100]. */
    private function isTaken(Doctor $doctor, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)
            ->where('starts_at', '<', ClinicClock::toUtc($end)->toDateTimeString())
            ->where('ends_at', '>', ClinicClock::toUtc($start)->toDateTimeString())
            ->exists();
    }

    /** @param list<array{CarbonImmutable, CarbonImmutable}> $slots */
    private function schedule(Doctor $doctor, Branch $branch, array $slots): PracticeSchedule
    {
        $attributes = [
            'doctor_id' => $doctor->id,
            'branch_id' => $branch->id,
            'day_of_week' => $slots[0][0]->dayOfWeekIso,
            'start_time' => $slots[0][0]->format('H:i:s'),
            'end_time' => $slots[count($slots) - 1][1]->format('H:i:s'),
            'session_duration_minutes' => self::SESSION_MINUTES,
        ];

        return PracticeSchedule::query()->where($attributes)->orderBy('id')->first()
            ?? PracticeSchedule::query()->create($attributes + ['default_capacity' => self::CAPACITY, 'is_active' => true]);
    }
}
