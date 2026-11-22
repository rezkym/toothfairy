<?php

namespace App\Actions\Admin;

use App\Enums\AssignmentStatus;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListUsers
{
    /**
     * Admin cabang [D-242 3c]: hanya akun dokter (pasangan aktif) dan asisten (assignment Active) di cabangnya, tanpa Admin/Superadmin/pasien
     * dan tanpa akun sendiri — definisi sama dengan `UserPolicy::inBranchScope`. Pelaku lain: semua akun, tidak berubah [P4].
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(?string $keyword, ?string $role, ?User $viewer = null): LengthAwarePaginator
    {
        $scoped = $viewer?->isBranchScopedAdmin() === true;

        return User::query()
            ->with(['roles' => fn ($query) => $query->orderBy('name'), 'permissions', 'adminBranches'])
            ->when($scoped, fn (Builder $query) => $query->with(['doctor.activeBranches', 'assistantAssignments'])->tap(fn (Builder $scope) => $this->restrictToBranchScope($scope, $viewer)))
            ->when($role !== null, fn ($query) => $query->role($role))
            ->when($keyword !== null, fn ($query) => $query->where(fn ($match) => $this->matchKeyword($match, $keyword ?? '')))
            ->orderBy('id')
            ->paginate(ListPagination::PER_PAGE)->withQueryString();
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function restrictToBranchScope(Builder $query, ?User $viewer): Builder
    {
        $branchIds = $viewer?->adminBranches->pluck('id')->all() ?? [];

        return $query->whereKeyNot($viewer?->id)
            ->whereDoesntHave('roles', fn ($roles) => $roles->whereIn('name', ['admin', 'superadmin']))
            ->where(fn (Builder $scope) => $scope
                ->whereIn('users.id', Doctor::query()->select('user_id')->whereIn('id', DoctorBranch::query()->select('doctor_id')->whereIn('branch_id', $branchIds)->where('is_active', true)))
                ->orWhereIn('users.id', DoctorAssistantAssignment::query()->select('assistant_user_id')->whereIn('branch_id', $branchIds)->where('status', AssignmentStatus::Active)));
    }

    /** Kata kunci berisi angka/pemisah nomor saja dicocokkan ke nomor HP ternormalisasi; selain itu ke nama. */
    private function matchKeyword(BuilderContract $query, string $keyword): void
    {
        if (preg_match('/^[\d\s+\-()]+$/', $keyword) === 1) {
            $digits = preg_replace('/\D/', '', $keyword) ?? '';
            $normalized = str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
            $query->where('phone', 'like', '%'.$this->escapeLike($normalized).'%');

            return;
        }

        $query->where('name', 'like', '%'.$this->escapeLike($keyword).'%');
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
