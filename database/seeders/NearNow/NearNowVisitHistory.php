<?php

namespace Database\Seeders\NearNow;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Riwayat per dokter [D-274]: kunjungan Selesai di tanggal lampau lewat Action yang sama dengan aplikasi. D-393: hanya di hari praktik
 * pola (slot pertama pola tanggal itu), rekam medis lengkap + odontogram, ditambah satu pendaftaran Tidak Hadir tanpa kunjungan
 * (keputusan orchestrator turunan D-393). Action menolak sesi yang sudah berakhir, jadi tiap langkah dijalankan dengan jam dibekukan
 * pada waktu langkah itu (jam dikembalikan oleh `atTime`).
 *
 * @phpstan-import-type Block from NearNowScheduleBlocks
 */
class NearNowVisitHistory
{
    private const VISITS_PER_DOCTOR = 4;

    private const NO_SHOWS_PER_DOCTOR = 1;

    /** Hari ISO tujuh hari lalu sama dengan hari ini, yang jadwalnya dekat jam sekarang; jadi hanya sampai enam hari lalu. */
    private const LOOKBACK_DAYS = 6;

    private const REGISTER_MINUTES_BEFORE_START = 30;

    private const SERVICE_START_MINUTES_AFTER_START = 5;

    private const SERVICE_END_MINUTES_AFTER_START = 45;

    private const NO_SHOW_MINUTES_AFTER_START = 15;

    public function __construct(
        private readonly NearNowAvailablePatient $available,
        private readonly NearNowSessions $sessions,
        private readonly NearNowWeekPattern $pattern,
        private readonly NearNowAppointmentFlow $flow,
        private readonly NearNowTestPatients $patients,
    ) {}

    /** @return array{visits: int, noShows: int, skipped: int, conflicts: int} Jumlah kunjungan Selesai dan Tidak Hadir riwayat baru; 0 bila sudah cukup. */
    public function seed(Doctor $doctor, Branch $branch): array
    {
        $today = ClinicClock::toBranchTimezone(now('UTC'), $branch->timezone)->startOfDay();
        [$practiceDates, $conflicts] = $this->practiceDates($doctor, $branch, $today);
        $patients = $this->patients->all()->values()->all();
        $patientOffset = $doctor->id * (self::VISITS_PER_DOCTOR + self::NO_SHOWS_PER_DOCTOR);
        $existingVisits = $this->existingVisitCount($doctor, $today);
        $visits = 0;
        $skipped = 0;

        foreach ($practiceDates as $blocks) {
            if ($existingVisits + $visits >= self::VISITS_PER_DOCTOR) {
                break;
            }

            $session = $this->sessions->emptySessionAt($doctor, $branch, $blocks[0]['available'][0], $blocks[0]);
            if ($session === null) {
                continue;
            }
            $patient = $this->available->pick($patients, $patientOffset + $existingVisits + $visits, $session, AppointmentStatus::Completed);
            if ($patient === null) {
                $skipped++;

                continue;
            }
            $this->completeVisit($session, $patient, $doctor->user()->firstOrFail());
            $visits++;
        }

        $noShows = $this->existingNoShowCount($doctor, $today) >= self::NO_SHOWS_PER_DOCTOR ? 0
            : $this->seedNoShow($doctor, $branch, $practiceDates, $patients, $patientOffset + self::VISITS_PER_DOCTOR);

        return ['visits' => $visits, 'noShows' => $noShows ?? 0, 'conflicts' => $conflicts, 'skipped' => $skipped + (int) ($noShows === null)];
    }

    /**
     * Blok pola per tanggal lampau (terbaru dulu), tanpa hari libur dan tanggal pengecualian.
     *
     * @return array{list<list<Block>>, int}
     */
    private function practiceDates(Doctor $doctor, Branch $branch, CarbonImmutable $today): array
    {
        $exceptionDates = ScheduleException::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->get()
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();
        $dates = [];
        $conflicts = 0;

        for ($daysAgo = 1; $daysAgo <= self::LOOKBACK_DAYS; $daysAgo++) {
            $date = $today->subDays($daysAgo);
            if (in_array($date->toDateString(), $exceptionDates, true)) {
                continue;
            }
            [$blocks, $skipped] = $this->pattern->historyBlocks($doctor, $branch, $date);
            $conflicts += $skipped;
            if ($blocks !== []) {
                $dates[] = $blocks;
            }
        }

        return [$dates, $conflicts];
    }

    /**
     * @param  list<list<Block>>  $practiceDates
     * @param  array<int,Patient>  $patients
     */
    private function seedNoShow(Doctor $doctor, Branch $branch, array $practiceDates, array $patients, int $offset): ?int
    {
        foreach (array_merge([], ...$practiceDates) as $block) {
            foreach ($block['available'] as $slot) {
                $session = $this->sessions->emptySessionAt($doctor, $branch, $slot, $block);
                if ($session === null) {
                    continue;
                }
                $patient = $this->available->pick($patients, $offset, $session, AppointmentStatus::NoShow);
                if ($patient === null) {
                    return null;
                }
                $this->markNoShow($session, $patient, $doctor->user()->firstOrFail());

                return 1;
            }
        }

        return 0;
    }

    private function completeVisit(AppointmentSession $session, Patient $patient, User $actor): void
    {
        $start = $session->starts_at;
        $appointment = $this->flow->atTime($start->subMinutes(self::REGISTER_MINUTES_BEFORE_START), fn () => $this->flow->register($patient, $session, $actor));
        $inService = $this->flow->atTime($start->addMinutes(self::SERVICE_START_MINUTES_AFTER_START),
            fn () => $this->flow->start($this->flow->checkIn($appointment, $actor), $actor));
        $this->flow->atTime($start->addMinutes(self::SERVICE_END_MINUTES_AFTER_START), fn () => $this->flow->complete($inService, $actor));
    }

    private function markNoShow(AppointmentSession $session, Patient $patient, User $actor): void
    {
        $start = $session->starts_at;
        $appointment = $this->flow->atTime($start->subMinutes(self::REGISTER_MINUTES_BEFORE_START), fn () => $this->flow->register($patient, $session, $actor));
        $this->flow->atTime($start->addMinutes(self::NO_SHOW_MINUTES_AFTER_START), fn () => $this->flow->advance($appointment, AppointmentStatus::NoShow, $actor));
    }

    private function existingVisitCount(Doctor $doctor, CarbonImmutable $today): int
    {
        return Visit::query()->where('doctor_id', $doctor->id)->whereNotNull('finished_at')->where('started_at', '<', ClinicClock::toUtc($today))
            ->whereHas('patient', fn (Builder $patient) => NearNowTestPatients::onlyMarked($patient))->count();
    }

    private function existingNoShowCount(Doctor $doctor, CarbonImmutable $today): int
    {
        return Appointment::query()->where('status', AppointmentStatus::NoShow)
            ->whereHas('patient', fn (Builder $patient) => NearNowTestPatients::onlyMarked($patient))
            ->whereHas('session', fn (Builder $session) => $session->where('doctor_id', $doctor->id)->where('starts_at', '<', ClinicClock::toUtc($today)))
            ->count();
    }
}
