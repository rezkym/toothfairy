<?php

namespace App\Actions\Assistants;

use App\Actions\Schedules\EnsureNoOverlappingDoctorSession;
use App\Actions\Schedules\GenerateSessions;
use App\Actions\Schedules\ReconcileAffectedSessions;
use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\UpdateDoctorLateTolerance;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use App\Support\AffectedSessionsRetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompleteAssignmentOnboarding
{
    public function __construct(
        private readonly UpdateDoctorLateTolerance $updateDoctorLateTolerance,
        private readonly SavePracticeSchedule $savePracticeSchedule,
        private readonly EnsureNoOverlappingDoctorSession $ensureNoOverlappingDoctorSession,
        private readonly ReconcileAffectedSessions $reconcileAffectedSessions,
        private readonly GenerateSessions $generateSessions,
        private readonly AffectedSessionsRetry $affectedSessionsRetry,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(DoctorAssistantAssignment $assignment, array $attributes, User $actor): DoctorAssistantAssignment
    {
        Gate::forUser($actor)->authorize('viewOnboarding', $assignment);

        return $this->affectedSessionsRetry->handle('assignment', fn (): DoctorAssistantAssignment => $this->complete($assignment, $attributes, $actor));
    }

    /** @param array<string, mixed> $attributes */
    private function complete(DoctorAssistantAssignment $assignment, array $attributes, User $actor): DoctorAssistantAssignment
    {
        return DB::transaction(function () use ($assignment, $attributes, $actor): DoctorAssistantAssignment {
            // D-1065: dokter lebih dulu agar tidak saling menunggu dengan perubahan cabang dan pencabutan penugasan.
            $doctor = Doctor::query()->lockForUpdate()->findOrFail($assignment->doctor_id);
            // D-680: kunci bersama cabang sesudah dokter, sebelum penugasan dan bacaan biasa lain.
            Branch::query()->whereKey($assignment->branch_id)->sharedLock()->firstOrFail();
            DoctorBranch::query()->where('doctor_id', $assignment->doctor_id)->where('branch_id', $assignment->branch_id)->lockForUpdate()->firstOrFail();
            $lockedAssignment = DoctorAssistantAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            Gate::forUser($actor)->authorize('viewOnboarding', $lockedAssignment);
            if ($lockedAssignment->status !== AssignmentStatus::PendingConfiguration) {
                throw ValidationException::withMessages(['assignment' => trans('assistants.assignment_not_pending')]);
            }

            $before = $this->snapshot($lockedAssignment);
            $saved = $this->saveSchedules($lockedAssignment, $attributes['practice_schedules'] ?? [], $actor);
            $hasActiveSchedule = PracticeSchedule::query()->where('doctor_id', $lockedAssignment->doctor_id)
                ->where('branch_id', $lockedAssignment->branch_id)->where('is_active', true)->exists();
            if (! $hasActiveSchedule) {
                throw ValidationException::withMessages(['practice_schedules' => trans('assistants.active_schedule_required')]);
            }
            // D-648: batas toleransi dihitung sesudah semua baris permintaan tersimpan, dalam transaksi dan kunci dokter yang sama.
            $this->updateDoctorLateTolerance->applyLocked($doctor, (int) $attributes['late_after_minutes'], $actor);

            $lockedAssignment->update(['status' => AssignmentStatus::Active, 'configured_at' => now()]);
            $this->recordCompletion($lockedAssignment, $doctor, $actor, $before);
            // Pemanggil memakai jadwal yang baru atau berubah untuk peringatan asisten dua cabang [D-650]; tidak disimpan ke database.
            $lockedAssignment->setRelation('savedSchedules', collect($saved));

            return $lockedAssignment;
        });
    }

    /**
     * Urutan tetap: simpan semua baris, batalkan atau tandai sesi lamanya, periksa durasi, jam buka, dan bentrok, lalu terbitkan. Dengan begitu dua
     * baris yang bertukar jam tidak ditolak karena urutan simpan atau karena sesi kosong lama baris lain (domains/03-schedule-sessions/data.md §3).
     *
     * @param  array<int, array<string, mixed>>  $schedules
     * @return array<int, PracticeSchedule> jadwal yang disimpan menurut urutan baris, termasuk yang tidak berubah
     *
     * @throws ValidationException
     */
    private function saveSchedules(DoctorAssistantAssignment $assignment, array $schedules, User $actor): array
    {
        $saved = [];
        foreach ($schedules as $index => $attributes) {
            $schedule = isset($attributes['id']) ? PracticeSchedule::query()
                ->where('doctor_id', $assignment->doctor_id)->where('branch_id', $assignment->branch_id)
                ->whereKey($attributes['id'])->lockForUpdate()->firstOrFail() : null;
            $saved[$index] = $this->savePracticeSchedule->handle($schedule, array_replace($attributes, [
                'doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id,
            ]), $actor, $assignment);
        }

        $this->reconcileAffectedSessions->handleSchedules($saved, $actor);

        $errors = [];
        foreach ($saved as $index => $schedule) {
            $durationMessage = $this->savePracticeSchedule->durationMessage($schedule);
            if ($durationMessage !== null) {
                $errors["practice_schedules.{$index}.session_duration_minutes"] = $durationMessage;
            }
            // D-503: jam buka dinilai sebelum bentrok, pada isian jam mulai yang sama.
            $message = $this->savePracticeSchedule->openingHoursMessage($schedule) ?? $this->ensureNoOverlappingDoctorSession->scheduleMessage($schedule);
            if ($message !== null) {
                $errors["practice_schedules.{$index}.start_time"] = $message;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $this->generateSessions->issueForSavedSchedules(array_values($saved));

        return $saved;
    }

    /** @param array<string, mixed> $before */
    private function recordCompletion(DoctorAssistantAssignment $assignment, Doctor $doctor, User $actor, array $before): void
    {
        activity('access')->causedBy($actor)->performedOn($assignment)->withProperties([
            'giver_user_id' => $doctor->user_id, 'receiver_user_id' => $assignment->assistant_user_id,
            'scope' => ['doctor_id' => $assignment->doctor_id, 'branch_id' => $assignment->branch_id, 'assignment_id' => $assignment->id],
            'before' => $before, 'after' => $this->snapshot($assignment),
        ])->log('complete_assignment_onboarding');
    }

    /** @return array<string, mixed> */
    private function snapshot(DoctorAssistantAssignment $assignment): array
    {
        return ['status' => $assignment->status->value, 'configured_at' => $assignment->configured_at?->toISOString(), 'revoked_at' => $assignment->revoked_at?->toISOString()];
    }
}
