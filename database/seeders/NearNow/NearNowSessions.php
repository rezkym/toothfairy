<?php

namespace Database\Seeders\NearNow;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Jadwal dan sesi uji yang dipakai bersama seeder jadwal [D-233, D-235] dan riwayat kunjungan [D-274]; bentuk sesi D-393. */
class NearNowSessions
{
    /**
     * Bentrok setengah terbuka dengan sesi dokter yang sama, cabang dan status apa pun [D-100], atau dengan slot asal sesi yang sudah
     * digeser [D-644]: slot itu pernah terbit, jadi tidak dibuat ulang.
     */
    public function isTaken(Doctor $doctor, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)
            ->where(function (Builder $query) use ($start, $end): void {
                foreach ([['starts_at', 'ends_at'], ['issued_starts_at', 'issued_ends_at']] as [$startColumn, $endColumn]) {
                    $query->orWhere(fn (Builder $interval) => $interval->where($startColumn, '<', ClinicClock::toUtc($end)->toDateTimeString())
                        ->where($endColumn, '>', ClinicClock::toUtc($start)->toDateTimeString()));
                }
            })
            ->exists();
    }

    /** Sesi dokter (cabang dan status apa pun) yang mulai pada tanggal lokal `$date`; dihitung dalam batas sesi harian D-393. */
    public function countOnDate(Doctor $doctor, CarbonImmutable $date): int
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)
            ->where('starts_at', '>=', ClinicClock::toUtc($date->startOfDay())->toDateTimeString())
            ->where('starts_at', '<', ClinicClock::toUtc($date->startOfDay()->addDay())->toDateTimeString())
            ->count();
    }

    /**
     * Sesi untuk slot bebas satu blok; jadwal praktik berbentuk seluruh blok (dipakai ulang bila identik).
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $blockSlots
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $freeSlots
     * @return list<AppointmentSession>
     */
    public function createSessions(Doctor $doctor, Branch $branch, array $blockSlots, array $freeSlots): array
    {
        $schedule = $this->schedule($doctor, $branch, $blockSlots);

        return array_map(fn (array $slot): AppointmentSession => AppointmentSession::query()->create([
            'doctor_id' => $doctor->id,
            'branch_id' => $branch->id,
            'practice_schedule_id' => $schedule->id,
            'starts_at' => ClinicClock::toUtc($slot[0]),
            'ends_at' => ClinicClock::toUtc($slot[1]),
            'issued_starts_at' => ClinicClock::toUtc($slot[0]),
            'issued_ends_at' => ClinicClock::toUtc($slot[1]),
            'capacity' => NearNowWeekPattern::CAPACITY,
            'state' => SessionState::Open,
            'queue_version' => 0,
            'current_appointment_id' => null,
        ]), $freeSlots);
    }

    /**
     * Sesi kosong dokter pada satu slot blok pola: sesi yang sudah ada (terbuka, tanpa pendaftaran) dipakai, slot bebas dibuatkan sesi
     * dengan jadwal blok itu, dan slot yang bentrok dengan sesi lain mengembalikan null.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}  $slot
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $blockSlots
     */
    public function emptySessionAt(Doctor $doctor, Branch $branch, array $slot, array $blockSlots): ?AppointmentSession
    {
        $existing = AppointmentSession::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)
            ->where('starts_at', ClinicClock::toUtc($slot[0])->toDateTimeString())->where('state', SessionState::Open)
            ->doesntHave('appointments')->first();
        if ($existing !== null) {
            return $existing;
        }

        return $this->isTaken($doctor, $slot[0], $slot[1]) ? null : $this->createSessions($doctor, $branch, $blockSlots, [$slot])[0];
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
            'session_duration_minutes' => NearNowWeekPattern::SESSION_MINUTES,
        ];

        return PracticeSchedule::query()->where($attributes)->orderBy('id')->first()
            ?? PracticeSchedule::query()->create($attributes + ['default_capacity' => NearNowWeekPattern::CAPACITY, 'is_active' => true]);
    }
}
