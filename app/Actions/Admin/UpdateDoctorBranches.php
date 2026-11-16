<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDoctorBranches
{
    public function __construct(private readonly CheckDoctorHasUnfinishedAppointments $hasUnfinishedAppointments) {}

    /**
     * `$branchIds` = himpunan cabang AKTIF yang diinginkan; pasangan dengan cabang nonaktif tidak disentuh.
     * Melepas = pasangan `is_active = false` (baris tidak dihapus); menghubungkan kembali = mengaktifkan baris lama.
     *
     * @param  array<int, int|string>  $branchIds
     *
     * @throws ValidationException
     */
    public function handle(Doctor $doctor, array $branchIds, User $actor): Doctor
    {
        return DB::transaction(function () use ($doctor, $branchIds, $actor): Doctor {
            $lockedDoctor = Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
            $pairs = DoctorBranch::query()->where('doctor_id', $lockedDoctor->id)->lockForUpdate()->get()->keyBy('branch_id');
            $wanted = array_map('intval', $branchIds);
            $activeBranches = Branch::query()->where('is_active', true)->orderBy('id')->pluck('name', 'id');

            $toRelease = $pairs->filter(fn (DoctorBranch $pair): bool => $pair->is_active
                && $activeBranches->has($pair->branch_id) && ! in_array($pair->branch_id, $wanted, true))->sortKeys();
            $toLink = array_filter($wanted, fn (int $id): bool => ! $pairs->get($id)?->is_active);

            if ($toRelease->isEmpty() && $toLink === []) {
                return $lockedDoctor;
            }

            $before = $this->activeBranchIds($lockedDoctor);
            $this->ensureCanRelease($lockedDoctor, $toRelease, $activeBranches);

            foreach ($toRelease as $pair) {
                $pair->update(['is_active' => false]);
            }
            foreach ($toLink as $branchId) {
                $pairs->has($branchId)
                    ? $pairs->get($branchId)?->update(['is_active' => true])
                    : DoctorBranch::query()->create(['doctor_id' => $lockedDoctor->id, 'branch_id' => $branchId, 'is_active' => true]);
            }

            $this->recordChange($lockedDoctor, $actor, $before);

            return $lockedDoctor;
        });
    }

    /**
     * @param  Collection<int, DoctorBranch>  $toRelease
     * @param  Collection<int, string>  $activeBranches
     *
     * @throws ValidationException
     */
    private function ensureCanRelease(Doctor $doctor, Collection $toRelease, Collection $activeBranches): void
    {
        foreach ($toRelease as $pair) {
            $name = $activeBranches->get($pair->branch_id);

            if (PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('branch_id', $pair->branch_id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['branch_ids' => trans('doctors.branch_has_active_schedule', ['branch' => $name])]);
            }

            if ($this->hasUnfinishedAppointments->handle($doctor, $pair->branch_id)) {
                throw ValidationException::withMessages(['branch_ids' => trans('doctors.branch_has_open_appointments', ['branch' => $name])]);
            }
        }
    }

    /** @return list<int> */
    private function activeBranchIds(Doctor $doctor): array
    {
        return array_values(DoctorBranch::query()->where('doctor_id', $doctor->id)->where('is_active', true)
            ->orderBy('branch_id')->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @param list<int> $before */
    private function recordChange(Doctor $doctor, User $actor, array $before): void
    {
        $user = $doctor->user()->firstOrFail();

        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id,
            'receiver_user_id' => $user->id,
            'scope' => ['doctor_id' => $doctor->id],
            'before' => ['branch_ids' => $before],
            'after' => ['branch_ids' => $this->activeBranchIds($doctor)],
        ])->log('update_doctor_branches');
    }
}
