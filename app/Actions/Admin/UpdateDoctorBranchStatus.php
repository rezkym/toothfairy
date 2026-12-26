<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDoctorBranchStatus
{
    public function __construct(private readonly EnsureDoctorBranchCanBeReleased $ensureCanRelease) {}

    /**
     * Aktif/nonaktifkan praktik dokter di SATU cabang (`doctor_branches.is_active`) [D-242 butir 3b, D-222 butir 1]. Baris tidak
     * dihapus. Nilai sama = tanpa tulis dan tanpa audit; audit memuat `scope.branch_id` [D-244 butir 5].
     *
     * @throws ValidationException
     */
    public function handle(Doctor $doctor, Branch $branch, bool $isActive, User $actor): DoctorBranch
    {
        return DB::transaction(function () use ($doctor, $branch, $isActive, $actor): DoctorBranch {
            // D-1065: samakan urutan dengan ubah seluruh cabang agar audit tidak menunggu dokter sambil memegang praktik.
            $doctor = Doctor::query()->sharedLock()->findOrFail($doctor->id);
            $pair = DoctorBranch::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->lockForUpdate()->firstOrFail();
            $before = $pair->is_active;
            if ($before === $isActive) {
                return $pair;
            }

            if (! $isActive) {
                $this->ensureCanRelease->handle($doctor, $branch->id, $branch->name, 'is_active');
            }

            $pair->update(['is_active' => $isActive]);
            $user = $doctor->user()->firstOrFail();

            activity('access')->causedBy($actor)->performedOn($user)->withProperties([
                'giver_user_id' => $actor->id,
                'receiver_user_id' => $user->id,
                'scope' => ['doctor_id' => $doctor->id, 'branch_id' => $branch->id],
                'before' => ['is_active' => $before],
                'after' => ['is_active' => $isActive],
            ])->log('update_doctor_branch_status');

            return $pair;
        });
    }
}
