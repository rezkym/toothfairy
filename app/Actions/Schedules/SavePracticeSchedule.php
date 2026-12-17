<?php

namespace App\Actions\Schedules;

use App\Enums\BranchOpeningState;
use App\Enums\IsoWeekday;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\AffectedSessionsRetry;
use App\Support\BranchOpeningHours;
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
        private readonly BranchOpeningHours $branchOpeningHours,
        private readonly ReconcileAffectedSessions $reconcileAffectedSessions,
        private readonly GenerateSessions $generateSessions,
        private readonly AffectedSessionsRetry $affectedSessionsRetry,
    ) {}

    /**
     * Dengan `$onboardingAssignment`, pembatalan sesi lama, pemeriksaan jam buka (`openingHoursMessage`), bentrok, durasi (`durationMessage`),
     * penerbitan, pengulangan, dan toleransi dijalankan pemanggil sesudah semua baris onboarding tersimpan. Jadwal baru di luar onboarding membawa `late_after_minutes`, wajib selama toleransi dokter kosong [D-648].
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(?PracticeSchedule $practiceSchedule, array $attributes, User $actor, ?DoctorAssistantAssignment $onboardingAssignment = null): PracticeSchedule
    {
        if ($onboardingAssignment !== null) {
            return $this->save($practiceSchedule, $attributes, $actor, $onboardingAssignment);
        }

        return $this->affectedSessionsRetry->handle('start_time', fn (): PracticeSchedule => $this->save($practiceSchedule, $attributes, $actor, null));
    }

    /** @param array<string, mixed> $attributes */
    private function save(?PracticeSchedule $practiceSchedule, array $attributes, User $actor, ?DoctorAssistantAssignment $onboardingAssignment): PracticeSchedule
    {
        $doctorId = $practiceSchedule->doctor_id ?? $attributes['doctor_id'];
        $branchId = (int) ($practiceSchedule->branch_id ?? $attributes['branch_id']);

        return DB::transaction(function () use ($practiceSchedule, $attributes, $actor, $onboardingAssignment, $doctorId, $branchId): PracticeSchedule {
            // D-100: kunci dokter lebih dulu, sebelum bacaan apa pun, agar dua simpanan dokter yang sama tidak lolos pemeriksaan bentrok bersamaan.
            $doctor = Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
            // D-680: kunci bersama cabang sesudah dokter, sebelum bacaan biasa lain; Action jam buka mengunci baris yang sama.
            $branch = Branch::query()->whereKey($branchId)->sharedLock()->firstOrFail();
            $schedule = $practiceSchedule === null ? new PracticeSchedule(['is_active' => true])
                : PracticeSchedule::query()->lockForUpdate()->findOrFail($practiceSchedule->id);
            $before = $schedule->exists ? $this->snapshot($schedule) : null;
            $fields = $schedule->exists ? array_diff(self::FIELDS, ['doctor_id', 'branch_id']) : self::FIELDS;
            $schedule->fill(Arr::only($attributes, $fields));
            $schedule->setRelation('branch', $branch);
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
                $openingMessage = $this->openingHoursMessage($schedule);
                if ($openingMessage !== null) {
                    throw ValidationException::withMessages(['start_time' => $openingMessage]);
                }
                // Sesi lama yang dibatalkan tidak lagi menempati jam dokter, jadi dibatalkan sebelum bentrok diperiksa dan slot baru terbit.
                $this->reconcileAffectedSessions->handleSchedules([$schedule], $actor);
                $this->ensureNoOverlappingDoctorSession->handleSchedule($schedule);
                $this->generateSessions->issueForSavedSchedules([$schedule]);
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

    /**
     * D-503, D-674: pesan bila jadwal yang baru disimpan berada di luar jam buka mingguan cabang pada hari itu, atau null. Hanya jadwal
     * yang menghasilkan slot baru diperiksa (syarat yang sama dengan bentrok, `PracticeSchedule::hasNewSlots`); jadwal lama yang hanya
     * berubah kuota atau dinonaktifkan tidak. Pengecualian jam buka per tanggal tidak dipakai: jadwal mingguan berlaku untuk banyak tanggal.
     */
    public function openingHoursMessage(PracticeSchedule $schedule): ?string
    {
        if (! $schedule->hasNewSlots()) {
            return null;
        }

        $opening = $this->branchOpeningHours->weeklyForDay($schedule->branch, $schedule->day_of_week);
        if ($opening->contains($schedule->start_time, $schedule->end_time)) {
            return null;
        }

        $day = IsoWeekday::from($schedule->day_of_week)->label();

        return match ($opening->state) {
            BranchOpeningState::NotConfigured => __('schedules.opening_hours_not_configured'),
            BranchOpeningState::Closed => __('schedules.branch_closed_day', ['day' => $day]),
            BranchOpeningState::Open => __('schedules.outside_opening_hours', ['day' => $day, 'hours' => $opening->range()]),
        };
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
