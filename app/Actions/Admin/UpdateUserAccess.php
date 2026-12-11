<?php

namespace App\Actions\Admin;

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateUserAccess
{
    /** Role dan labelnya menurut domains/02-access-organization/spec.md §6.2, urut tampil. */
    public const ROLE_LABELS = [
        'patient' => 'Pasien',
        'assistant' => 'Asisten',
        'doctor' => 'Dokter',
        'admin' => 'Admin',
        'superadmin' => 'Superadmin',
    ];

    /** Role yang boleh diberi/dicabut lewat `admin/users`; `doctor` dan `patient` dijaga data terkait [D-213]. */
    public const ASSIGNABLE_ROLES = ['assistant', 'admin', 'superadmin'];

    /** Izin non-klinis yang boleh diberikan langsung per pengguna, urut domains/02-access-organization/spec.md §6.3 [D-213]. */
    public const ASSIGNABLE_PERMISSIONS = [
        'appointments.manage', 'patients.manage', 'patients.move-account', 'schedules.manage', 'queue.manage',
        'reports.view', 'reports.export', 'users.manage', 'branches.manage', 'settings.manage',
        'consent-texts.manage', 'audit-log.view', 'whatsapp.manage',
    ];

    public function __construct(private readonly EnsureActiveSuperadminRemains $ensureActiveSuperadminRemains) {}

    /**
     * @param  list<string>  $roles  Set lengkap role yang dapat diubah; role lain milik akun dipertahankan.
     * @param  list<string>  $permissions  Set lengkap izin langsung yang dapat diubah; izin langsung lain dipertahankan.
     * @param  list<int|string>  $branchIds  Set lengkap cabang AKTIF Admin [D-244 butir 1]; kaitan ke cabang nonaktif dipertahankan.
     *
     * @throws ValidationException
     */
    public function handle(User $target, array $roles, array $permissions, User $actor, array $branchIds = []): User
    {
        return DB::transaction(function () use ($target, $roles, $permissions, $actor, $branchIds): User {
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);
            $currentRoles = $this->sorted($lockedTarget->getRoleNames()->all());
            $currentPermissions = $this->sorted($lockedTarget->getDirectPermissions()->pluck('name')->all());
            $newRoles = $this->sorted([...array_diff($currentRoles, self::ASSIGNABLE_ROLES), ...$roles]);
            $newPermissions = $this->sorted([...array_diff($currentPermissions, self::ASSIGNABLE_PERMISSIONS), ...$permissions]);
            $currentBranchIds = $this->linkedBranchIds($lockedTarget);
            $newBranchIds = $this->newBranchIds($newRoles, $permissions, $currentBranchIds, $branchIds);

            if ($newRoles === $currentRoles && $newPermissions === $currentPermissions && $newBranchIds === $currentBranchIds) {
                return $lockedTarget;
            }

            $this->ensureRolesCanBeRevoked($lockedTarget, $currentRoles, $newRoles);
            $lockedTarget->syncRoles($newRoles);
            $lockedTarget->syncPermissions($newPermissions);
            $lockedTarget->adminBranches()->sync($newBranchIds);
            $lockedTarget->unsetRelation('adminBranches');

            $before = ['roles' => $currentRoles, 'permissions' => $currentPermissions];
            $after = ['roles' => $newRoles, 'permissions' => $newPermissions];
            if (in_array('admin', $currentRoles, true) || in_array('admin', $newRoles, true)) {
                $names = Branch::query()->whereIn('id', [...$currentBranchIds, ...$newBranchIds])->pluck('name', 'id');
                $before['branches'] = $this->branchList($currentBranchIds, $names);
                $after['branches'] = $this->branchList($newBranchIds, $names);
            }

            activity('access')->causedBy($actor)->performedOn($lockedTarget)->withProperties([
                'giver_user_id' => $actor->id,
                'receiver_user_id' => $lockedTarget->id,
                'scope' => ['assignment_ids' => []],
                'before' => $before,
                'after' => $after,
            ])->log('update_user_access');

            return $lockedTarget;
        });
    }

    /**
     * Semua cabang yang dikaitkan ke akun (aktif maupun nonaktif), urut id; baris dikunci selama transaksi.
     *
     * @return list<int>
     */
    private function linkedBranchIds(User $target): array
    {
        return array_values(DB::table('admin_branches')->where('admin_user_id', $target->id)->orderBy('branch_id')->lockForUpdate()
            ->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * Set kaitan cabang sesudah perubahan [D-244 butir 1]: bukan Admin → kosong (semua dilepas); Admin → cabang aktif yang dikirim
     * (dicek ulang aktif/ada di dalam transaksi dengan kunci) ditambah kaitan lama ke cabang nonaktif (dipertahankan).
     *
     * @param  list<string>  $newRoles
     * @param  list<string>  $permissions
     * @param  list<int>  $currentBranchIds
     * @param  list<int|string>  $branchIds
     * @return list<int>
     *
     * @throws ValidationException
     */
    private function newBranchIds(array $newRoles, array $permissions, array $currentBranchIds, array $branchIds): array
    {
        if (! in_array('admin', $newRoles, true)) {
            return [];
        }

        if ($permissions !== []) {
            throw ValidationException::withMessages(['permissions' => trans('users.admin_no_permissions')]);
        }

        $wanted = array_values(array_unique(array_map('intval', $branchIds)));
        $active = Branch::query()->whereIn('id', $wanted)->where('is_active', true)->lockForUpdate()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        if ($wanted === [] || count($active) !== count($wanted)) {
            throw ValidationException::withMessages(['branch_ids' => $wanted === [] ? trans('users.admin_branch_required') : trans('validation.exists', ['attribute' => trans('validation.attributes.branch_ids')])]);
        }

        $retained = Branch::query()->whereIn('id', $currentBranchIds)->where('is_active', false)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $ids = array_values(array_unique([...$wanted, ...$retained]));
        sort($ids);

        return $ids;
    }

    /**
     * @param  list<int>  $ids
     * @param  Collection<int, string>  $names
     * @return list<array{id: int, name: string}>
     */
    private function branchList(array $ids, Collection $names): array
    {
        return array_map(fn (int $id): array => ['id' => $id, 'name' => (string) $names->get($id)], $ids);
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
