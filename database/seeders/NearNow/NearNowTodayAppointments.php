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
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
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
        private readonly NearNowAppointmentFlow $flow,
        private readonly NearNowTestPatients $patients,
    ) {}

    /** @return int Jumlah pendaftaran baru; 0 bila dokter sudah punya pendaftaran uji hari ini. */
    public function seed(Doctor $doctor, Branch $branch, User $accountOwner): int
    {
        $today = ClinicClock::toBranchTimezone(now('UTC'), $branch->timezone)->startOfDay();
        if ($this->alreadySeeded($doctor, $today)) {
            return 0;
        }

        $actor = $doctor->user()->firstOrFail();
        $online = $this->patients->online($accountOwner)->values()->all();
        $offline = $this->patients->offline()->values()->all();
        $offlineIndex = $doctor->id * $this->stepsPerDoctor(AppointmentSource::Offline);
        $onlineIndex = $doctor->id * $this->stepsPerDoctor(AppointmentSource::Online);
        $created = 0;

        foreach ($this->emptySessions($doctor, $branch, $today) as $position => $session) {
            foreach (self::SESSION_PLANS[$position] as [$source, $status]) {
                $patient = $source === AppointmentSource::Online
                    ? $online[$onlineIndex++ % count($online)]
                    : $offline[$offlineIndex++ % count($offline)];
                $this->book($patient, $session, $source, $status, $actor);
                $created++;
            }
        }

        return $created;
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
            ->whereHas('session', fn (Builder $session) => $session->where('doctor_id', $doctor->id)
                ->where('starts_at', '>=', ClinicClock::toUtc($today))->where('starts_at', '<', ClinicClock::toUtc($today->addDay())))
            ->exists();
    }

    /** @return Collection<int, AppointmentSession> Sesi terbuka hari ini yang belum berakhir dan belum punya pendaftaran. */
    private function emptySessions(Doctor $doctor, Branch $branch, CarbonImmutable $today): Collection
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)
            ->where('state', SessionState::Open)->where('ends_at', '>', now('UTC'))
            ->where('starts_at', '>=', ClinicClock::toUtc($today))->where('starts_at', '<', ClinicClock::toUtc($today->addDay()))
            ->doesntHave('appointments')->orderBy('starts_at')->limit(count(self::SESSION_PLANS))->get();
    }

    /** Pasien per sumber yang dipakai satu dokter; dokter berikutnya mulai dari pasien sesudahnya. */
    private function stepsPerDoctor(AppointmentSource $source): int
    {
        return count(array_filter(array_merge(...self::SESSION_PLANS), fn (array $step): bool => $step[0] === $source));
    }
}
