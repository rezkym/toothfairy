<?php

namespace Database\Seeders\NearNow;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use App\Support\BranchOpeningHours;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Database\Seeders\NearNowScheduleSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pendaftaran uji hari ini per dokter [D-274]: status beragam di sesi-sesi kosong berikutnya. D-393: sesi berkuota 1, jadi satu
 * status yang memakai kuota per sesi (Dibatalkan tidak memakai kuota) dan sesi kelima hari ini dibiarkan kosong. Terlambat tidak
 * dipaksa: hanya MarkLateAppointments yang boleh menandainya.
 */
class NearNowTodayAppointments
{
    /** Satu daftar per sesi kosong, urut waktu: [sumber, status akhir]. @var list<list<array{AppointmentSource, AppointmentStatus}>> */
    private const SESSION_PLANS = [
        [[AppointmentSource::Offline, AppointmentStatus::Cancelled], [AppointmentSource::Offline, AppointmentStatus::InService]],
        [[AppointmentSource::Offline, AppointmentStatus::Waiting]],
        [[AppointmentSource::Online, AppointmentStatus::PendingApproval]],
        [[AppointmentSource::Online, AppointmentStatus::Registered]],
    ];

    public function __construct(
        private readonly NearNowAvailablePatient $available,
        private readonly BranchOpeningHours $hours,
        private readonly NearNowAppointmentFlow $flow,
        private readonly NearNowTestPatients $patients,
    ) {}

    /** @return array{int,int,int} Hari ini, titipan, langkah tanpa pasien. */
    public function seed(Doctor $doctor, Branch $branch, User $accountOwner, bool $busy): array
    {
        $today = ClinicClock::toBranchTimezone(now('UTC'), $branch->timezone)->startOfDay();
        if ($this->alreadySeeded($doctor, $today)) {
            return [0, 0, 0];
        }

        $actor = $doctor->user()->firstOrFail();
        $online = $this->patients->online($accountOwner)->values()->all();
        $offline = $this->patients->offline()->values()->all();
        $offlineIndex = $doctor->id * $this->stepsPerDoctor(AppointmentSource::Offline);
        $onlineIndex = $doctor->id * $this->stepsPerDoctor(AppointmentSource::Online);
        $created = $later = $skipped = 0;
        $beforeOpening = $this->hours->forDate($branch, $today)->startsAtUtc?->isFuture() === true;
        $sessions = $this->emptySessions($doctor, $branch, $today, $today->addDay());
        $future = $this->emptySessions($doctor, $branch, $today->addDay(), $today->addDays(NearNowScheduleSeeder::WEEK_DAYS_AHEAD + 1));

        foreach (self::SESSION_PLANS as $position => $steps) {
            $session = $sessions->get($position);
            $deferred = $session === null;
            if ($deferred && $steps[0][0] === AppointmentSource::Online) {
                $session = $future->shift();
            }
            if ($session === null) {
                continue;
            }
            foreach ($steps as [$source, $target]) {
                $status = $this->target($target, $beforeOpening, $busy);
                $patient = $source === AppointmentSource::Online
                    ? $this->available->pick($online, $onlineIndex++, $session, false)
                    : $this->available->pick($offline, $offlineIndex++, $session, $status === AppointmentStatus::InService);
                if ($patient === null) {
                    $skipped++;

                    continue;
                }
                $this->book($patient, $session, $source, $status, $actor);
                $deferred ? $later++ : $created++;
            }
        }

        return [$created, $later, $skipped];
    }

    private function target(AppointmentStatus $status, bool $beforeOpening, bool $busy): AppointmentStatus
    {
        if ($beforeOpening && in_array($status, [AppointmentStatus::Waiting, AppointmentStatus::InService], true)) {
            return AppointmentStatus::Registered;
        }

        return $busy && $status === AppointmentStatus::InService ? AppointmentStatus::Waiting : $status;
    }

    private function book(Patient $patient, AppointmentSession $session, AppointmentSource $source, AppointmentStatus $status, User $actor): void
    {
        if ($source === AppointmentSource::Online) {
            $appointment = $this->flow->submitOnline($patient, $session);
            if ($status !== AppointmentStatus::PendingApproval) {
                $this->flow->approve($appointment, $actor);
            }

            return;
        }

        $this->flow->advance($this->flow->register($patient, $session, $actor), $status, $actor);
    }

    private function alreadySeeded(Doctor $doctor, CarbonImmutable $today): bool
    {
        return Appointment::query()
            ->whereHas('patient', NearNowTestPatients::onlyMarked(...))
            ->whereHas('session', fn (Builder $session) => $session->where('doctor_id', $doctor->id))
            ->where('created_at', '>=', ClinicClock::toUtc($today))->where('created_at', '<', ClinicClock::toUtc($today->addDay()))
            ->exists();
    }

    /** @return Collection<int, AppointmentSession> */
    private function emptySessions(Doctor $doctor, Branch $branch, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)
            ->where('state', SessionState::Open)->where('ends_at', '>', now('UTC'))
            ->where('starts_at', '>=', ClinicClock::toUtc($from))->where('starts_at', '<', ClinicClock::toUtc($until))
            ->doesntHave('appointments')->orderBy('starts_at')->get()
            ->filter(function (AppointmentSession $session) use ($branch): bool {
                $start = ClinicClock::toBranchTimezone($session->starts_at, $branch->timezone);
                $end = ClinicClock::toBranchTimezone($session->ends_at, $branch->timezone);

                return $start->isSameDay($end) && $this->hours->forDate($branch, $start)->contains($start->format('H:i'), $end->format('H:i'));
            })->values();
    }

    /** Pasien per sumber yang dipakai satu dokter; dokter berikutnya mulai dari pasien sesudahnya. */
    private function stepsPerDoctor(AppointmentSource $source): int
    {
        return count(array_filter(array_merge(...self::SESSION_PLANS), fn (array $step): bool => $step[0] === $source));
    }
}
