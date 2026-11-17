<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Database\Factories\DoctorBranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['doctor_id', 'branch_id', 'is_active'])]
class DoctorBranch extends Model
{
    /** @use HasFactory<DoctorBranchFactory> */
    use HasFactory;

    /** @param Builder<DoctorBranch> $query */
    public function scopeOperableBy(Builder $query, User $user, string $permission = 'schedules.manage'): void
    {
        if (! $user->can($permission)) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($user->hasRole('superadmin')) {
            return;
        }

        $query->where('doctor_branches.is_active', true)
            ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true))
            ->whereHas('doctor', fn (Builder $doctor) => $doctor->where('is_active', true))
            ->where(function (Builder $scope) use ($user): void {
                $scope->whereHas('doctor', fn (Builder $doctor) => $doctor->where('user_id', $user->id));
                if ($user->hasRole('assistant')) {
                    $scope->orWhereExists(DoctorAssistantAssignment::query()->selectRaw('1')
                        ->whereColumn('doctor_assistant_assignments.doctor_id', 'doctor_branches.doctor_id')
                        ->whereColumn('doctor_assistant_assignments.branch_id', 'doctor_branches.branch_id')
                        ->where('assistant_user_id', $user->id)->where('status', AssignmentStatus::Active));
                }
                // Admin cabang [D-242, D-244 butir 4]: praktik di cabang miliknya (syarat pasangan, cabang, dan dokter aktif di atas tetap).
                if ($user->hasRole('admin')) {
                    $scope->orWhereExists(DB::table('admin_branches')->selectRaw('1')
                        ->whereColumn('admin_branches.branch_id', 'doctor_branches.branch_id')
                        ->where('admin_branches.admin_user_id', $user->id));
                }
            });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
