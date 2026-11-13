<?php

namespace App\Actions\Admin;

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateUserAccess
{
    /** Role dan labelnya menurut glossary §3, urut tampil. */
    public const ROLE_LABELS = [
        'patient' => 'Pasien',
        'assistant' => 'Asisten',
        'doctor' => 'Dokter',
        'admin' => 'Admin',
        'superadmin' => 'Superadmin',
    ];

    /** Role yang boleh diberi/dicabut lewat `admin/users`; `doctor` dan `patient` dijaga data terkait [D-213]. */
    public const ASSIGNABLE_ROLES = ['assistant', 'admin', 'superadmin'];

    /** Izin non-klinis yang boleh diberikan langsung per pengguna, urut glossary §4 [D-213]. */
    public const ASSIGNABLE_PERMISSIONS = [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage', 'queue.manage',
        'reports.view', 'reports.export', 'users.manage', 'branches.manage', 'settings.manage',
        'consent-texts.manage', 'audit-log.view', 'whatsapp.manage',
    ];

    public function __construct(private readonly EnsureActiveSuperadminRemains $ensureActiveSuperadminRemains) {}

    /**
     * @param  list<string>  $roles  Set lengkap role yang dapat diubah; role lain milik akun dipertahankan.
     * @param  list<string>  $permissions  Set lengkap izin langsung yang dapat diubah; izin langsung lain dipertahankan.
     *
     * @throws ValidationException
     */
    public function handle(User $target, array $roles, array $permissions, User $actor): User
    {
        return DB::transaction(function () use ($target, $roles, $permissions, $actor): User {
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);
            $currentRoles = $this->sorted($lockedTarget->getRoleNames()->all());
            $currentPermissions = $this->sorted($lockedTarget->getDirectPermissions()->pluck('name')->all());
            $newRoles = $this->sorted([...array_diff($currentRoles, self::ASSIGNABLE_ROLES), ...$roles]);
            $newPermissions = $this->sorted([...array_diff($currentPermissions, self::ASSIGNABLE_PERMISSIONS), ...$permissions]);

            if ($newRoles === $currentRoles && $newPermissions === $currentPermissions) {
                return $lockedTarget;
            }

            $this->ensureRolesCanBeRevoked($lockedTarget, $currentRoles, $newRoles);
            $lockedTarget->syncRoles($newRoles);
            $lockedTarget->syncPermissions($newPermissions);

            activity('access')->causedBy($actor)->performedOn($lockedTarget)->withProperties([
                'giver_user_id' => $actor->id,
                'receiver_user_id' => $lockedTarget->id,
                'scope' => ['assignment_ids' => []],
                'before' => ['roles' => $currentRoles, 'permissions' => $currentPermissions],
                'after' => ['roles' => $newRoles, 'permissions' => $newPermissions],
            ])->log('update_user_access');

            return $lockedTarget;
        });
    }

    /**
     * @param  list<string>  $currentRoles
     * @param  list<string>  $newRoles
     */
    private function ensureRolesCanBeRevoked(User $target, array $currentRoles, array $newRoles): void
    {
        $revoked = array_diff($currentRoles, $newRoles);

        if (in_array('assistant', $revoked, true) && $this->hasOpenAssignments($target)) {
            throw ValidationException::withMessages(['roles' => trans('users.assistant_has_assignments')]);
        }

        if (in_array('superadmin', $revoked, true) && $target->account_status === AccountStatus::Active) {
            $this->ensureActiveSuperadminRemains->handle($target, 'roles');
        }
    }

    private function hasOpenAssignments(User $target): bool
    {
        return DoctorAssistantAssignment::query()->where('assistant_user_id', $target->id)
            ->whereIn('status', [AssignmentStatus::Active, AssignmentStatus::PendingConfiguration])
            ->lockForUpdate()->exists();
    }

    /**
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        $unique = array_values(array_unique($names));
        sort($unique, SORT_STRING);

        return $unique;
    }
}
