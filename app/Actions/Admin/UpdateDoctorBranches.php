<?php

namespace App\Actions\Admin;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDoctorBranches
{
    public function __construct(private readonly EnsureDoctorBranchCanBeReleased $ensureCanRelease) {}

    /**
     * `$branchIds` = himpunan cabang AKTIF yang diinginkan; pasangan dengan cabang nonaktif tidak disentuh.
     * Melepas = pasangan `is_active = false` (baris tidak dihapus); menghubungkan kembali = mengaktifkan baris lama.
     * Pelaku Admin cabang hanya menyentuh cabang yang ia pegang: pasangan dengan cabang lain dipertahankan apa adanya dan audit hanya
     * memuat cabang dalam lingkupnya [D-628 butir 2 dan audit].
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
            $visible = $actor->isBranchScopedAdmin() ? $actor->activeAdminBranchIds() : null;

            $inScope = fn (int $branchId): bool => $visible === null || in_array($branchId, $visible, true);

            $toRelease = $pairs->filter(fn (DoctorBranch $pair): bool => $pair->is_active && $inScope($pair->branch_id)
                && $activeBranches->has($pair->branch_id) && ! in_array($pair->branch_id, $wanted, true))->sortKeys();
            $toLink = array_filter($wanted, fn (int $id): bool => $inScope($id) && ! $pairs->get($id)?->is_active);

            if ($toRelease->isEmpty() && $toLink === []) {
                return $lockedDoctor;
            }

            $before = $this->activeBranchIds($lockedDoctor, $visible);
            $this->ensureCanRelease($lockedDoctor, $toRelease, $activeBranches);

            foreach ($toRelease as $pair) {
                $pair->update(['is_active' => false]);
            }
            foreach ($toLink as $branchId) {
                $pairs->has($branchId)
                    ? $pairs->get($branchId)?->update(['is_active' => true])
                    : DoctorBranch::query()->create(['doctor_id' => $lockedDoctor->id, 'branch_id' => $branchId, 'is_active' => true]);
            }

            $this->recordChange($lockedDoctor, $actor, $before, $visible);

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
            $this->ensureCanRelease->handle($doctor, $pair->branch_id, (string) $activeBranches->get($pair->branch_id), 'branch_ids');
        }
    }

    /**
     * @param  list<int>|null  $limitTo  null = semua cabang (Superadmin)
     * @return list<int>
     */
    private function activeBranchIds(Doctor $doctor, ?array $limitTo = null): array
    {
        return array_values(DoctorBranch::query()->where('doctor_id', $doctor->id)->where('is_active', true)
            ->when($limitTo !== null, fn ($query) => $query->whereIn('branch_id', $limitTo))
            ->orderBy('branch_id')->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  list<int>  $before
     * @param  list<int>|null  $limitTo
     */
    private function recordChange(Doctor $doctor, User $actor, array $before, ?array $limitTo): void
    {
        $user = $doctor->user()->firstOrFail();
        $after = $this->activeBranchIds($doctor, $limitTo);
        // Pelaku Admin: cabang yang tercatat sebagai lingkup (dan tampil di riwayat cabang) hanya yang dipegangnya dan terdampak.
        $affected = collect([...$before, ...$after])->unique()->sort()->values()->all();

        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id,
            'receiver_user_id' => $user->id,
            'scope' => ['doctor_id' => $doctor->id, ...($limitTo === null ? [] : ['branch_ids' => $affected])],
            'before' => ['branch_ids' => $before],
            'after' => ['branch_ids' => $after],
        ])->log('update_doctor_branches');
    }
}
