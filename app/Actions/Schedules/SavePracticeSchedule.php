<?php

namespace App\Actions\Schedules;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SavePracticeSchedule
{
    private const FIELDS = ['doctor_id', 'branch_id', 'day_of_week', 'start_time', 'end_time', 'session_duration_minutes', 'default_capacity', 'is_active'];

    public function __construct(
        private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession,
        private readonly UpdateDoctorLateTolerance $updateDoctorLateTolerance,
    ) {}

    /**
     * Dengan `$onboardingAssignment`, pemeriksaan bentrok dan durasi (`durationMessage`) serta toleransi dijalankan pemanggil sesudah
     * semua baris onboarding tersimpan. Jadwal baru di luar onboarding membawa `late_after_minutes`, wajib selama toleransi dokter kosong [D-648].
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(?PracticeSchedule $practiceSchedule, array $attributes, User $actor, ?DoctorAssistantAssignment $onboardingAssignment = null): PracticeSchedule
    {
        $doctorId = $practiceSchedule->doctor_id ?? $attributes['doctor_id'];

        return DB::transaction(function () use ($practiceSchedule, $attributes, $actor, $onboardingAssignment, $doctorId): PracticeSchedule {
            // D-100: kunci dokter lebih dulu, sebelum bacaan apa pun, agar dua simpanan dokter yang sama tidak lolos pemeriksaan bentrok bersamaan.
            $doctor = Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
            $schedule = $practiceSchedule === null ? new PracticeSchedule(['is_active' => true])
                : PracticeSchedule::query()->lockForUpdate()->findOrFail($practiceSchedule->id);
            $before = $schedule->exists ? $this->snapshot($schedule) : null;
            $fields = $schedule->exists ? array_diff(self::FIELDS, ['doctor_id', 'branch_id']) : self::FIELDS;
            $schedule->fill(Arr::only($attributes, $fields));
            $this->authorizeSchedule($schedule, $actor, $onboardingAssignment);
            $this->normalizeSchedule($schedule);
            if ($schedule->end_time <= $schedule->start_time) {
                throw ValidationException::withMessages(['end_time' => trans('schedules.end_time_after_start')]);
            }

            // D-647: durasi dinilai dari nilai akhir saat jadwal baru atau jam/durasi berubah; ubah kuota atau status saja tidak dinilai ulang.
            if ($onboardingAssignment === null && (! $schedule->exists || $schedule->isDirty(['start_time', 'end_time', 'session_duration_minutes']))) {
                $message = $this->durationMessage($schedule);
                if ($message !== null) {
                    throw ValidationException::withMessages(['session_duration_minutes' => $message]);
                }
            }

            if ($schedule->exists && ! $schedule->isDirty()) {
                return $schedule;
            }

            $isNew = ! $schedule->exists;
            $schedule->save();
            if ($onboardingAssignment === null) {
                $this->ensureNoOverlappingDoctorSession->handleSchedule($schedule);
            }
            activity('schedules')->causedBy($actor)->performedOn($schedule)->withProperties([
                'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
                'before' => $before, 'after' => $this->snapshot($schedule),
            ])->log($before === null ? 'create_practice_schedule' : 'update_practice_schedule');
            if ($isNew && $onboardingAssignment === null) {
                $this->updateDoctorLateTolerance->fillWhenEmpty($doctor, isset($attributes['late_after_minutes']) ? (int) $attributes['late_after_minutes'] : null, $actor);
            }

            return $schedule;
        });
    }

    /** D-647: durasi sesi tidak melebihi menit antara jam mulai dan jam selesai jadwal; null bila sesuai. */
    public function durationMessage(PracticeSchedule $schedule): ?string
    {
        $blockMinutes = (int) CarbonImmutable::parse($schedule->start_time)->diffInMinutes(CarbonImmutable::parse($schedule->end_time));

        if ($schedule->session_duration_minutes <= $blockMinutes) {
            return null;
        }

        return __('schedules.duration_above_block', ['minutes' => $blockMinutes]);
    }

    private function authorizeSchedule(PracticeSchedule $schedule, User $actor, ?DoctorAssistantAssignment $onboardingAssignment): void
    {
        if ($onboardingAssignment !== null) {
            Gate::forUser($actor)->authorize('configureOnboarding', [$schedule, $onboardingAssignment]);

            return;
        }

        if ($schedule->exists) {
            Gate::forUser($actor)->authorize('update', $schedule);

            return;
        }

        Gate::forUser($actor)->authorize('create', [PracticeSchedule::class,
            Doctor::query()->findOrFail($schedule->doctor_id), Branch::query()->findOrFail($schedule->branch_id),
        ]);
    }

    private function normalizeSchedule(PracticeSchedule $schedule): void
    {
        foreach (['doctor_id', 'branch_id', 'day_of_week', 'session_duration_minutes', 'default_capacity'] as $field) {
            $schedule->setAttribute($field, (int) $schedule->getAttribute($field));
        }
        $schedule->start_time = substr($schedule->start_time, 0, 5).':00';
        $schedule->end_time = substr($schedule->end_time, 0, 5).':00';
    }

    /** @return array<string, mixed> */
    private function snapshot(PracticeSchedule $schedule): array
    {
        return array_replace($schedule->only(self::FIELDS), [
            'start_time' => substr($schedule->start_time, 0, 5), 'end_time' => substr($schedule->end_time, 0, 5),
        ]);
    }
}
