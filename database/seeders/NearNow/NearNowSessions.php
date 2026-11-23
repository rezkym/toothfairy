<?php

namespace Database\Seeders\NearNow;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;

/** Jadwal dan sesi uji yang dipakai bersama seeder jadwal [D-233, D-235] dan riwayat kunjungan [D-274]. */
class NearNowSessions
{
    public const SESSION_MINUTES = 30;

    public const CAPACITY = 5;

    public const FULL_DAY_START = '08:00';

    public const FULL_DAY_END = '16:00';

    /**
     * Slot 30 menit jadwal penuh satu tanggal: FULL_DAY_START sampai FULL_DAY_END (D-235).
     *
     * @return list<array{CarbonImmutable, CarbonImmutable}>
     */
    public function fullDaySlots(CarbonImmutable $date): array
    {
        $dayEnd = $date->setTimeFromTimeString(self::FULL_DAY_END);
        $slots = [];

        for ($start = $date->setTimeFromTimeString(self::FULL_DAY_START); $start->addMinutes(self::SESSION_MINUTES)->lessThanOrEqualTo($dayEnd); $start = $start->addMinutes(self::SESSION_MINUTES)) {
            $slots[] = [$start, $start->addMinutes(self::SESSION_MINUTES)];
        }

        return $slots;
    }

    /** Bentrok setengah terbuka dengan sesi dokter yang sama, cabang dan status apa pun [D-100]. */
    public function isTaken(Doctor $doctor, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return AppointmentSession::query()->where('doctor_id', $doctor->id)
            ->where('starts_at', '<', ClinicClock::toUtc($end)->toDateTimeString())
            ->where('ends_at', '>', ClinicClock::toUtc($start)->toDateTimeString())
            ->exists();
    }

    /**
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $slots
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $freeSlots
     * @return list<AppointmentSession>
     */
    public function createSessions(Doctor $doctor, Branch $branch, array $slots, array $freeSlots): array
    {
        $schedule = $this->schedule($doctor, $branch, $slots);

        return array_map(fn (array $slot): AppointmentSession => AppointmentSession::query()->create([
            'doctor_id' => $doctor->id,
            'branch_id' => $branch->id,
            'practice_schedule_id' => $schedule->id,
            'starts_at' => ClinicClock::toUtc($slot[0]),
            'ends_at' => ClinicClock::toUtc($slot[1]),
            'capacity' => self::CAPACITY,
            'state' => SessionState::Open,
            'queue_version' => 0,
            'current_appointment_id' => null,
        ]), $freeSlots);
    }

    /**
     * Sesi kosong dokter pada satu slot: sesi yang sudah ada (terbuka, tanpa pendaftaran) dipakai, slot bebas dibuatkan sesi
     * dari jadwal penuh tanggal itu, dan slot yang bentrok dengan sesi lain mengembalikan null.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}  $slot
     */
    public function emptySessionAt(Doctor $doctor, Branch $branch, array $slot): ?AppointmentSession
    {
        $existing = AppointmentSession::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)
            ->where('starts_at', ClinicClock::toUtc($slot[0])->toDateTimeString())->where('state', SessionState::Open)
            ->doesntHave('appointments')->first();
        if ($existing !== null) {
            return $existing;
        }

        return $this->isTaken($doctor, $slot[0], $slot[1])
            ? null
            : $this->createSessions($doctor, $branch, $this->fullDaySlots($slot[0]->startOfDay()), [$slot])[0];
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
