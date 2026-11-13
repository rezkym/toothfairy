<?php

namespace App\Actions\Admin;

use App\Actions\Auth\InvalidateOtherSessions;
use App\Enums\AccountStatus;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateUserAccountStatus
{
    /** Status "belum selesai" yang menahan penonaktifan akun dokter [D-213]. */
    private const UNFINISHED_STATUSES = [
        AppointmentStatus::PendingApproval, AppointmentStatus::Registered, AppointmentStatus::Waiting,
        AppointmentStatus::InService, AppointmentStatus::Late,
    ];

    public function __construct(
        private readonly EnsureActiveSuperadminRemains $ensureActiveSuperadminRemains,
        private readonly InvalidateOtherSessions $invalidateSessions,
    ) {}

    /** @throws ValidationException */
    public function handle(User $target, AccountStatus $status, User $actor): User
    {
        return DB::transaction(function () use ($target, $status, $actor): User {
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);
            $before = $lockedTarget->account_status;

            if ($before === $status) {
                return $lockedTarget;
            }

            if ($status === AccountStatus::Inactive) {
                $this->ensureCanBeDeactivated($lockedTarget);
            }

            // remember_token tidak ada di #[Fillable]; dirotasi agar cookie "ingat saya" tidak memulihkan akun nonaktif (pola D-199/D-204).
            $lockedTarget->forceFill([
                'account_status' => $status,
                ...($status === AccountStatus::Inactive ? ['remember_token' => Str::random(60)] : []),
            ])->save();

            activity('access')->causedBy($actor)->performedOn($lockedTarget)->withProperties([
                'giver_user_id' => $actor->id,
                'receiver_user_id' => $lockedTarget->id,
                'scope' => ['assignment_ids' => []],
                'before' => ['account_status' => $before->value],
                'after' => ['account_status' => $status->value],
            ])->log('update_account_status');

            if ($status === AccountStatus::Inactive) {
                $this->invalidateSessions->handle($lockedTarget);
            }

            return $lockedTarget;
        });
    }

    private function ensureCanBeDeactivated(User $target): void
    {
        if ($target->hasRole('superadmin')) {
            $this->ensureActiveSuperadminRemains->handle($target, 'account_status');
        }

        if ($this->doctorHasUnfinishedAppointments($target)) {
            throw ValidationException::withMessages(['account_status' => trans('users.doctor_has_open_appointments')]);
        }
    }

    private function doctorHasUnfinishedAppointments(User $target): bool
    {
        return Appointment::query()->whereIn('status', self::UNFINISHED_STATUSES)
            ->whereHas('session', fn (Builder $sessions) => $sessions->where('ends_at', '>', now())
                ->whereHas('doctor', fn (Builder $doctors) => $doctors->where('user_id', $target->id)))
            ->exists();
    }
}
