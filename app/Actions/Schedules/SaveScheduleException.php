<?php

namespace App\Actions\Schedules;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\ScheduleException;
use App\Models\User;
use App\Support\AffectedSessionsRetry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveScheduleException
{
    public function __construct(
        private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession,
        private readonly ReconcileAffectedSessions $reconcileAffectedSessions,
        private readonly AffectedSessionsRetry $affectedSessionsRetry,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(?ScheduleException $scheduleException, array $attributes, User $actor): ScheduleException
    {
        return $this->affectedSessionsRetry->handle('date', fn (): ScheduleException => $this->save($scheduleException, $attributes, $actor));
    }

    /** @param array<string, mixed> $attributes */
    private function save(?ScheduleException $scheduleException, array $attributes, User $actor): ScheduleException
    {
        $doctorId = $scheduleException->doctor_id ?? $attributes['doctor_id'];
        $branchId = (int) ($scheduleException->branch_id ?? $attributes['branch_id']);
        try {
            return DB::transaction(function () use ($scheduleException, $attributes, $actor, $doctorId, $branchId): ScheduleException {
                // D-100: kunci dokter lebih dulu, sebelum bacaan apa pun (alasan di `SavePracticeSchedule`); D-680: lalu kunci bersama cabang.
                Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
                $branch = Branch::query()->whereKey($branchId)->sharedLock()->firstOrFail();
                $exception = $scheduleException === null ? new ScheduleException(['reason' => null, 'created_by_user_id' => $actor->id])
                    : ScheduleException::query()->lockForUpdate()->findOrFail($scheduleException->id);
                $before = $exception->exists ? $this->snapshot($exception) : null;
                $exception->fill(Arr::only($attributes, $exception->exists ? ['date', 'reason'] : ['doctor_id', 'branch_id', 'date', 'reason']));
                $this->authorizeException($exception, $actor);
                if ($exception->exists && ! $exception->isDirty()) {
                    return $exception;
                }

                $exception->save();
                if ($before === null || $exception->wasChanged('date')) {
                    $this->reconcileAffectedSessions->handleDoctorException($exception, $branch, $actor, $before['date'] ?? null);
                }
                if ($before !== null && $exception->wasChanged('date')) {
                    $this->ensureNoOverlappingDoctorSession->handleReopenedDate($exception, $before['date']);
                }
                activity('schedules')->causedBy($actor)->performedOn($exception)->withProperties([
                    'doctor_id' => $exception->doctor_id, 'branch_id' => $exception->branch_id,
                    'before' => $before, 'after' => $this->snapshot($exception),
                ])->log($before === null ? 'create_schedule_exception' : 'update_schedule_exception');

                return $exception;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Unique scope+date tetap melindungi dua permintaan yang lolos validasi bersamaan.
            throw ValidationException::withMessages(['date' => trans('validation.unique', ['attribute' => trans('validation.attributes.date')])]);
        }
    }

    private function authorizeException(ScheduleException $exception, User $actor): void
    {
        if ($exception->exists) {
            Gate::forUser($actor)->authorize('update', $exception);

            return;
        }

        Gate::forUser($actor)->authorize('create', [ScheduleException::class,
            Doctor::query()->findOrFail($exception->doctor_id), Branch::query()->findOrFail($exception->branch_id),
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(ScheduleException $exception): array
    {
        return [
            'doctor_id' => (int) $exception->doctor_id, 'branch_id' => (int) $exception->branch_id,
            'date' => $exception->date->toDateString(), 'reason' => $exception->reason, 'created_by_user_id' => $exception->created_by_user_id,
        ];
    }
}
