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
 * jam sekarang (zona cabang). Dijalankan manual dan tidak dipanggil DatabaseSeeder. Hanya local/testing [D-206].
 */
class NearNowScheduleSeeder extends Seeder
{
    private const SESSION_COUNT = 4;

    private const SESSION_MINUTES = 30;

    private const CAPACITY = 5;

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

    /** @return int|null Jumlah sesi baru; null bila dokter dilewati. */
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
        // Seperti GenerateSessions: tanggal pengecualian dokter di cabang itu tidak diberi sesi.
        if (ScheduleException::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)
            ->where('date', $nowLocal->toDateString())->exists()) {
            return $this->skip($doctor, "ada pengecualian jadwal hari ini di {$branch->name}.");
        }

        $slots = $this->slots($nowLocal);
        if ($slots === []) {
            return $this->skip($doctor, 'terlalu dekat tengah malam.');
        }

        $freeSlots = array_values(array_filter($slots, fn (array $slot): bool => ! $this->isTaken($doctor, $slot[0], $slot[1])));
        if ($freeSlots === []) {
            return $this->skip($doctor, 'semua slot sudah terisi sesi lain.');
        }

        if ($pairs->isEmpty()) {
            DoctorBranch::query()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'is_active' => true]);
            $this->command?->info("{$doctor->display_name}: dihubungkan ke cabang pilot {$branch->name}.");
        }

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

        $first = $freeSlots[0][0];
        $last = $freeSlots[count($freeSlots) - 1][1];
        $line = sprintf('%s — %s: %d sesi baru (%s–%s %s).', $doctor->display_name, $branch->name,
            count($freeSlots), $first->format('H:i'), $last->format('H:i'), $first->format('T'));
        if (count($freeSlots) < count($slots)) {
            $line .= ' '.(count($slots) - count($freeSlots)).' slot dilewati karena sudah ada sesi.';
        }
        $this->command?->info($line);

        return count($freeSlots);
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
