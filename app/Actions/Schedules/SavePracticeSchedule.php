<?php

namespace App\Actions\Schedules;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SavePracticeSchedule
{
    private const FIELDS = ['doctor_id', 'branch_id', 'day_of_week', 'start_time', 'end_time', 'session_duration_minutes', 'default_capacity', 'is_active'];

    public function __construct(private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession) {}

    /**
     * Dengan `$onboardingAssignment`, pemeriksaan bentrok dijalankan pemanggil sesudah semua baris onboarding tersimpan.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(?PracticeSchedule $practiceSchedule, array $attributes, User $actor, ?DoctorAssistantAssignment $onboardingAssignment = null): PracticeSchedule
    {
        $doctorId = $practiceSchedule->doctor_id ?? $attributes['doctor_id'];

        return DB::transaction(function () use ($practiceSchedule, $attributes, $actor, $onboardingAssignment, $doctorId): PracticeSchedule {
            // D-100: kunci dokter lebih dulu, sebelum bacaan apa pun, agar dua simpanan dokter yang sama tidak lolos pemeriksaan bentrok bersamaan.
            Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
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

            if ($schedule->exists && ! $schedule->isDirty()) {
                return $schedule;
            }

            $schedule->save();
            if ($onboardingAssignment === null) {
                $this->ensureNoOverlappingDoctorSession->handleSchedule($schedule);
            }
            activity('schedules')->causedBy($actor)->performedOn($schedule)->withProperties([
                'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
                'before' => $before, 'after' => $this->snapshot($schedule),
            ])->log($before === null ? 'create_practice_schedule' : 'update_practice_schedule');

            return $schedule;
        });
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
