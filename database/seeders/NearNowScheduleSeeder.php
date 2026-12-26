<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\BranchOpening;
use App\Support\BranchOpeningHours;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\NearNow\NearNowScheduleBlocks;
use Database\Seeders\NearNow\NearNowSessions;
use Database\Seeders\NearNow\NearNowSettings;
use Database\Seeders\NearNow\NearNowTestPatients;
use Database\Seeders\NearNow\NearNowTodayAppointments;
use Database\Seeders\NearNow\NearNowVisitHistory;
use Database\Seeders\NearNow\NearNowWeekPattern;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Block from NearNowScheduleBlocks
 *
 * Alat uji visual [D-233], bukan fitur aplikasi: jadwal dan sesi untuk setiap dokter aktif dengan jam dekat jam sekarang (zona cabang),
 * ditambah jadwal 6 hari berikutnya [D-235]. D-393: sesi 60 menit kapasitas 1, pola mingguan per dokter (hari libur, jam berbeda),
 * maksimal 5 sesi per dokter per hari termasuk hari ini. Bila ada akun pasien demo aktif, setiap dokter juga mendapat pendaftaran
 * hari ini dan riwayat uji [D-274]. Dijalankan manual dan tidak dipanggil DatabaseSeeder. Hanya local/testing/staging [D-206, D-394].
 */
class NearNowScheduleSeeder extends Seeder
{
    public function __construct(
        private readonly NearNowSettings $settings,
        private readonly BranchOpeningHours $hours,
        private readonly NearNowSessions $sessions,
        private readonly NearNowScheduleBlocks $schedules,
        private readonly NearNowWeekPattern $pattern,
        private readonly NearNowTestPatients $patients,
        private readonly NearNowTodayAppointments $todayAppointments,
        private readonly NearNowVisitHistory $visitHistory,
    ) {}

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            $this->command?->warn('Seeder uji jadwal hanya berjalan di local/testing/staging; tidak ada yang diubah.');

            return;
        }

        // Action jam buka mengulang transaksi sendiri dan harus menjadi pemanggil terluar.
        foreach (Doctor::query()->where('is_active', true)->orderBy('id')->get() as $doctor) {
            [$branch] = $this->practice($doctor);
            if ($branch !== null && ($message = $this->settings->fillHours($branch)) !== null) {
                $this->command?->info($message);
            }
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped): void {
            $accountOwner = $this->prepareTestPatients();
            $practices = [];
            foreach (Doctor::query()->orderBy('id')->lockForUpdate()->get() as $doctor) {
                $count = $this->seedDoctor($doctor, $practices);
                if ($count === null) {
                    $skipped++;
                } else {
                    $created += $count;
                }
            }
            if ($accountOwner !== null) {
                $this->seedAppointments($practices, $accountOwner);
            }
        });

        $this->command?->info("Sesi dibuat: {$created}; dokter dilewati: {$skipped}.");
    }

    /** D-274, D-393: pasien uji hanya dibuat bila ada akun pasien demo aktif (pendaftaran online butuh pemilik akun); tanpa itu dilewati dengan peringatan. */
    private function prepareTestPatients(): ?User
    {
        $accountOwner = $this->patients->accountOwner();
        if ($accountOwner === null) {
            $this->command?->warn('Pendaftaran dan kunjungan uji dilewati: belum ada akun pasien aktif berpasien; jalankan DemoDataSeeder dulu.');

            return null;
        }

        // D-393 butir 3: odontogram dan pilihan tindakan kunjungan Selesai memakai kondisi gigi baku dan tindakan bawaan (idempoten).
        $this->callSilent(ToothConditionSeeder::class);
        $this->callSilent(TreatmentSeeder::class);
        $this->command?->info("Pasien uji baru: {$this->patients->topUp($accountOwner)}.");

        return $accountOwner;
    }

    /**
     * @param  list<array{Doctor, Branch}>  $practices  diisi dengan pasangan dokter dan cabang yang diproses, untuk pendaftaran uji
     * @return int|null Jumlah sesi baru (hari ini + minggu); null bila dokter tidak diproses sama sekali.
     */
    private function seedDoctor(Doctor $doctor, array &$practices): ?int
    {
        if (! $doctor->is_active) {
            return $this->skip($doctor, 'dokter nonaktif.');
        }

        [$branch, $unpaired] = $this->practice($doctor);
        if ($branch === null) {
            return $this->skip($doctor, $unpaired
                ? 'belum punya cabang praktik dan cabang pilot tidak ditemukan atau nonaktif.'
                : 'cabang praktiknya sudah dilepas atau cabangnya nonaktif.');
        }

        if (! $branch->openingHours()->exists()) {
            return $this->skip($doctor, "{$branch->name} belum memiliki jam buka dan tanpa Superadmin aktif.");
        }
        $nowLocal = ClinicClock::toBranchTimezone(CarbonImmutable::now('UTC'), $branch->timezone);
        // Seperti GenerateSessions: tanggal pengecualian dokter di cabang itu tidak diberi sesi; D-235: dilewati per tanggal.
        $exceptionDates = ScheduleException::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->get()
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();

        $today = $this->plan($doctor, $branch, $nowLocal->startOfDay(), [$this->pattern->nearNowSlots($nowLocal, $this->hours->forDate($branch, $nowLocal))], $exceptionDates, true);
        $week = [];
        for ($ahead = 1; $ahead <= NearNowWeekPattern::WEEK_DAYS_AHEAD; $ahead++) {
            $date = $nowLocal->startOfDay()->addDays($ahead);
            $week[] = $this->plan($doctor, $branch, $date, $this->pattern->blocks($doctor, $date), $exceptionDates, false);
        }

        $plans = array_filter([$today, ...$week], fn (array $plan): bool => $plan['created'] > 0);
        $this->writePlans($doctor, $branch, $unpaired, $plans);

        if (($message = $this->settings->fillTolerance($doctor)) !== null) {
            $this->command?->info($message);
        }
        $this->reportToday($doctor, $branch, $today);
        $this->reportWeek($doctor, $branch, $nowLocal->startOfDay(), $week);
        if (! $unpaired || $plans !== []) {
            $practices[] = [$doctor, $branch];
        }

        return array_sum(array_column($plans, 'created'));
    }

    /**
     * @param  array<int, array{blocks: list<Block>, free: list<list<array{CarbonImmutable, CarbonImmutable}>>}>  $plans
     */
    private function writePlans(Doctor $doctor, Branch $branch, bool $unpaired, array $plans): void
    {
        if ($unpaired && $plans !== []) {
            DoctorBranch::query()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
            $this->command?->info("{$doctor->display_name}: dihubungkan ke cabang pilot {$branch->name}.");
        }

        foreach ($plans as $plan) {
            foreach ($plan['blocks'] as $index => $block) {
                if ($plan['free'][$index] !== []) {
                    $this->sessions->createSessions($doctor, $branch, $block, $plan['free'][$index]);
                }
            }
        }
    }

    /**
     * Rencana satu tanggal per blok: slot bebas (tidak bentrok, D-100) dibatasi sampai jumlah rencana tanggal itu dikurangi sesi dokter
     * yang sudah ada pada tanggal itu (D-393: maksimal 5 sesi per hari); alasan bila tidak ada sesi baru (null untuk hari libur pola).
     *
     * @param  list<list<array{CarbonImmutable, CarbonImmutable}>>  $blocks
     * @param  array<int, string>  $exceptionDates
     * @return array{date: CarbonImmutable, blocks: list<Block>, free: list<list<array{CarbonImmutable, CarbonImmutable}>>, created: int, taken: int, limited: int, conflicts: int, outside: int, isHoliday: bool, reason: string|null}
     */
    private function plan(Doctor $doctor, Branch $branch, CarbonImmutable $date, array $blocks, array $exceptionDates, bool $isToday): array
    {
        $isException = in_array($date->toDateString(), $exceptionDates, true);
        $blocks = $isException ? [] : array_values(array_filter($blocks));
        $opening = $this->hours->forDate($branch, $date);
        $original = count(array_merge([], ...$blocks));
        $weekly = $this->pattern->within($blocks, $this->hours->weeklyForDay($branch, $date->dayOfWeekIso));
        [$blocks, $conflicts] = $this->schedules->split($doctor, $branch, $weekly, $opening);
        $available = array_column($blocks, 'available');
        $plannedCount = count(array_merge([], ...$available)) + $conflicts;
        $isHoliday = ! $isException && ! $isToday && $original === 0;
        $budget = max(0, $plannedCount - ($plannedCount > 0 ? $this->sessions->countOnDate($doctor, $date) : 0));
        $free = [];
        $freeCount = 0;
        foreach ($available as $block) {
            $blockFree = array_values(array_filter($block, fn (array $slot): bool => ! $this->sessions->isTaken($doctor, $slot[0], $slot[1])));
            $freeCount += count($blockFree);
            $free[] = array_slice($blockFree, 0, max(0, $budget - count(array_merge([], ...$free))));
        }
        $created = count(array_merge([], ...$free));
        $plan = ['date' => $date, 'blocks' => $blocks, 'free' => $free, 'created' => $created, 'conflicts' => $conflicts, 'taken' => $plannedCount - $conflicts - $freeCount,
            'limited' => $freeCount - $created, 'outside' => $original - $plannedCount, 'isHoliday' => $isHoliday];

        return $plan + ['reason' => $this->skipReason($plan + ['hasWeeklySlots' => $weekly !== []], $opening, $isException, $isToday, $original)];
    }

    /** @param array{hasWeeklySlots: bool, created: int, limited: int, conflicts: int, outside: int, isHoliday: bool} $plan */
    private function skipReason(array $plan, BranchOpening $opening, bool $isException, bool $isToday, int $original): ?string
    {
        if ($plan['created'] > 0) {
            return null;
        }

        return match (true) {
            $isException => 'ada pengecualian jadwal',
            $plan['isHoliday'] => null,
            ! $opening->isOpen() => 'cabang tutup',
            $isToday && $original === 0 && $opening->endsAtUtc?->isFuture() => 'terlalu dekat tengah malam',
            $isToday && $original > 0 && ! $plan['hasWeeklySlots'] && $opening->endsAtUtc?->isFuture() => 'semua slot yang direncanakan di luar jam buka mingguan',
            $plan['outside'] === $original && $isToday => 'tidak ada slot tersisa di dalam jam buka',
            $plan['outside'] === $original => 'di luar jam buka',
            $plan['limited'] > 0 => 'batas sesi per hari sudah tercapai',
            $plan['conflicts'] > 0 => 'ada irisan dengan jadwal lain',
            default => 'semua slot sudah terisi sesi lain',
        };
    }

    /**
     * D-638: riwayat semua dokter dibuat lebih dulu daripada set hari ini; pasien Sedang Diperiksa hari ini (milik dokter mana pun)
     * membuat Panggil riwayat ditolak aturan satu pemeriksaan aktif per dokter dan per pasien.
     *
     * @param  list<array{Doctor, Branch}>  $practices
     */
    private function seedAppointments(array $practices, User $accountOwner): void
    {
        $histories = [];
        $busy = [];
        foreach ($practices as $index => [$doctor, $branch]) {
            $active = Appointment::query()->with(['patient', 'session.branch'])->where('status', AppointmentStatus::InService)
                ->whereHas('session', fn ($query) => $query->where('doctor_id', $doctor->id))->first();
            $busy[$index] = $active;
            if ($active !== null) {
                $time = ClinicClock::toBranchTimezone($active->session->starts_at, $active->session->branch->timezone)->format('d/m H:i');
                $this->command?->warn("{$doctor->display_name}: {$active->patient->name} masih Sedang Diperiksa di sesi {$time}. Riwayat dilewati dan tidak ada pemeriksaan baru sampai ditandai Selesai.");
            }
            $histories[$index] = $active === null ? $this->visitHistory->seed($doctor, $branch) : ['visits' => 0, 'noShows' => 0, 'skipped' => 0, 'conflicts' => 0];
            if ($histories[$index]['conflicts'] > 0) {
                $this->command?->warn("{$doctor->display_name} — riwayat:".$this->conflictNote($histories[$index]['conflicts']));
            }
            if ($histories[$index]['skipped'] > 0) {
                $this->command?->warn("{$doctor->display_name}: {$histories[$index]['skipped']} langkah riwayat dilewati karena tidak ada pasien bebas.");
            }
        }
        foreach ($practices as $index => [$doctor, $branch]) {
            [$today, $later, $skipped] = $this->todayAppointments->seed($doctor, $branch, $accountOwner, $busy[$index]);
            if ($later > 0) {
                $this->command?->info("{$doctor->display_name}: {$later} titipan pada hari praktik berikutnya.");
            }
            if ($skipped > 0) {
                $this->command?->warn("{$doctor->display_name}: {$skipped} langkah dilewati karena tidak ada pasien bebas.");
            }
            $this->command?->info("{$doctor->display_name} — pendaftaran uji hari ini: {$today}; kunjungan riwayat: {$histories[$index]['visits']}; tidak hadir riwayat: {$histories[$index]['noShows']}.");
        }
    }

    /** @param array{date: CarbonImmutable, blocks: list<Block>, free: list<list<array{CarbonImmutable, CarbonImmutable}>>, created: int, taken: int, limited: int, conflicts: int, outside: int, isHoliday: bool, reason: string|null} $plan */
    private function reportToday(Doctor $doctor, Branch $branch, array $plan): void
    {
        if ($plan['created'] === 0) {
            $this->command?->warn("{$doctor->display_name} — {$branch->name}: hari ini dilewati: {$plan['reason']}.".$this->slotNotes(0, 0, $plan['outside']).$this->conflictNote($plan['conflicts']));

            return;
        }

        $free = array_merge([], ...$plan['free']);
        $first = $free[0][0];
        $this->command?->info(sprintf('%s — %s: %d sesi baru (%s–%s %s).', $doctor->display_name, $branch->name,
            $plan['created'], $first->format('H:i'), $free[count($free) - 1][1]->format('H:i'), $first->format('T')).$this->slotNotes($plan['taken'], $plan['limited'], $plan['outside']).$this->conflictNote($plan['conflicts']));
    }

    /** @param list<array{date: CarbonImmutable, blocks: list<Block>, free: list<list<array{CarbonImmutable, CarbonImmutable}>>, created: int, taken: int, limited: int, conflicts: int, outside: int, isHoliday: bool, reason: string|null}> $week */
    private function reportWeek(Doctor $doctor, Branch $branch, CarbonImmutable $today, array $week): void
    {
        $holidays = array_map(fn (array $plan): string => $plan['date']->format('d/m'), array_filter($week, fn (array $plan): bool => $plan['isHoliday']));
        $this->command?->info(sprintf('%s — %s: %d sesi baru %s–%s (praktik %s %s%s).', $doctor->display_name, $branch->name,
            array_sum(array_column($week, 'created')), $today->addDay()->format('d/m'), $today->addDays(NearNowWeekPattern::WEEK_DAYS_AHEAD)->format('d/m'),
            $this->pattern->label($doctor), $today->format('T'), $holidays === [] ? '' : '; libur '.implode(', ', $holidays))
            .$this->slotNotes(array_sum(array_column($week, 'taken')), array_sum(array_column($week, 'limited')), array_sum(array_column($week, 'outside'))).$this->conflictNote(array_sum(array_column($week, 'conflicts'))));

        $skipped = array_filter($week, fn (array $plan): bool => $plan['reason'] !== null);
        if ($skipped !== []) {
            $this->command?->warn("{$doctor->display_name} — tanggal dilewati: ".implode(', ', array_map(
                fn (array $plan): string => "{$plan['date']->format('d/m')} ({$plan['reason']})", $skipped)).'.');
        }
    }

    private function conflictNote(int $count): string
    {
        return $count > 0 ? " {$count} slot dilewati karena beririsan dengan jadwal lain." : '';
    }

    private function slotNotes(int $taken, int $limited, int $outside): string
    {
        return ($taken > 0 ? " {$taken} slot dilewati karena sudah ada sesi." : '')
            .($limited > 0 ? " {$limited} slot tidak dibuat karena batas sesi per hari." : '')
            .($outside > 0 ? " {$outside} slot di luar jam buka." : '');
    }

    private function skip(Doctor $doctor, string $reason): null
    {
        $this->command?->warn("{$doctor->display_name} dilewati: {$reason}");

        return null;
    }

    /** @return array{Branch|null, bool} */
    private function practice(Doctor $doctor): array
    {
        // D-229: pasangan yang sengaja dilepas atau cabang nonaktif tidak diaktifkan ulang; hanya dokter tanpa pasangan sama sekali yang dihubungkan.
        $pairs = DoctorBranch::query()->with('branch')->where('doctor_id', $doctor->id)->orderBy('id')->get();
        $pair = $pairs->first(fn (DoctorBranch $pair): bool => $pair->is_active && $pair->branch->is_active);
        $branch = $pair !== null ? $pair->branch : ($pairs->isEmpty() ? $this->pilotBranch() : null);

        return [$branch, $pairs->isEmpty()];
    }

    private function pilotBranch(): ?Branch
    {
        return Branch::query()->where('name', config('clinic.pilot_branch_name'))->where('is_active', true)->orderBy('id')->first();
    }
}
