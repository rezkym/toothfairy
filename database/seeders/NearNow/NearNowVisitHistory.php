<?php

namespace Database\Seeders\NearNow;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Visit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Riwayat kunjungan selesai per dokter [D-274]: sesi di tanggal lampau lewat Action yang sama dengan aplikasi. Action menolak sesi
 * yang sudah berakhir, jadi tiap langkah dijalankan dengan jam dibekukan pada waktu langkah itu (jam dikembalikan oleh `atTime`).
 */
class NearNowVisitHistory
{
    private const VISITS_PER_DOCTOR = 4;

    /** Hari ISO tujuh hari lalu sama dengan hari ini, yang jadwalnya dekat jam sekarang; jadi hanya sampai enam hari lalu. */
    private const LOOKBACK_DAYS = 6;

    private const SLOT_START = '10:00';

    private const REGISTER_MINUTES_BEFORE_START = 30;

    private const SERVICE_START_MINUTES_AFTER_START = 5;

    private const SERVICE_END_MINUTES_AFTER_START = 25;

    public function __construct(
        private readonly NearNowSessions $sessions,
        private readonly NearNowAppointmentFlow $flow,
        private readonly NearNowTestPatients $patients,
    ) {}

    /** @return int Jumlah kunjungan riwayat baru; 0 bila dokter sudah punya cukup kunjungan riwayat pasien uji. */
    public function seed(Doctor $doctor, Branch $branch): int
    {
        $today = ClinicClock::toBranchTimezone(now('UTC'), $branch->timezone)->startOfDay();
        $missing = self::VISITS_PER_DOCTOR - $this->existingCount($doctor, $today);
        $patients = $this->patients->all()->values()->all();
        $exceptionDates = ScheduleException::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->get()
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();
        $created = 0;

        for ($daysAgo = 1; $daysAgo <= self::LOOKBACK_DAYS && $created < $missing; $daysAgo++) {
            $date = $today->subDays($daysAgo);
            $start = $date->setTimeFromTimeString(self::SLOT_START);
            $session = in_array($date->toDateString(), $exceptionDates, true) ? null
                : $this->sessions->emptySessionAt($doctor, $branch, [$start, $start->addMinutes(NearNowSessions::SESSION_MINUTES)]);
            if ($session === null) {
                continue;
            }

            $this->visit($doctor, $session->starts_at, $patients[($doctor->id * self::VISITS_PER_DOCTOR + $created) % count($patients)], $session);
            $created++;
        }

        return $created;
    }

    private function visit(Doctor $doctor, CarbonInterface $start, Patient $patient, AppointmentSession $session): void
    {
        $actor = $doctor->user()->firstOrFail();
        $appointment = $this->flow->atTime($start->subMinutes(self::REGISTER_MINUTES_BEFORE_START), fn () => $this->flow->register($patient, $session, $actor));
        $inService = $this->flow->atTime($start->addMinutes(self::SERVICE_START_MINUTES_AFTER_START),
            fn () => $this->flow->start($this->flow->checkIn($appointment, $actor), $actor));
        $this->flow->atTime($start->addMinutes(self::SERVICE_END_MINUTES_AFTER_START), fn () => $this->flow->complete($inService, $actor));
    }

    private function existingCount(Doctor $doctor, CarbonImmutable $today): int
    {
        return Visit::query()->where('doctor_id', $doctor->id)->whereNotNull('finished_at')->where('started_at', '<', ClinicClock::toUtc($today))
            ->whereHas('patient', fn (Builder $patient) => NearNowTestPatients::onlyMarked($patient))->count();
    }
}
