<?php

namespace App\Actions\Admin;

use App\Enums\AssignmentStatus;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Support\ListPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListDoctors
{
    /**
     * Daftar dokter urut ID [D-255]; kata kunci dicocokkan ke nama tampil dan nama akun. Admin cabang [D-244 P6]: hanya dokter yang
     * berpasangan dengan cabangnya, dengan pasangan di cabangnya (aktif maupun nonaktif) di relasi `branchPairs` dan jumlah asisten
     * hanya di cabangnya di atribut `assistants_count` (tanpa nama atau ID cabang lain). Pelaku lain: cabang aktif berpasangan aktif
     * dan jumlah asisten unik lintas cabang. Semua relasi dimuat sekali per halaman (tanpa N+1).
     *
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function handle(?string $keyword, User $viewer): LengthAwarePaginator
    {
        $branchIds = $viewer->isBranchScopedAdmin() ? $viewer->adminBranches()->pluck('branches.id') : null;

        $doctors = Doctor::query()->with('user')
            ->when($keyword !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('display_name', 'like', LikeContains::pattern((string) $keyword))
                ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', LikeContains::pattern((string) $keyword)))))
            ->when($branchIds === null,
                fn (Builder $query) => $query->with(['branches' => fn ($branches) => $branches->where('branches.is_active', true)
                    ->wherePivot('is_active', true)->orderBy('branches.id')])
                    ->addSelect(['assistants_count' => DoctorAssistantAssignment::query()->selectRaw('COUNT(DISTINCT assistant_user_id)')
                        ->whereColumn('doctor_id', 'doctors.id')->where('status', AssignmentStatus::Active)]),
                fn (Builder $query) => $query->whereIn('id', DoctorBranch::query()->select('doctor_id')->whereIn('branch_id', $branchIds)))
            ->orderBy('id')
            ->paginate(ListPagination::PER_PAGE)->withQueryString();

        if ($branchIds !== null) {
            $this->attachBranchScope($doctors, $branchIds);
        }

        return $doctors;
    }

    /**
     * @param  LengthAwarePaginator<int, Doctor>  $doctors
     * @param  Collection<int, int>  $branchIds
     */
    private function attachBranchScope(LengthAwarePaginator $doctors, Collection $branchIds): void
    {
        $doctorIds = $doctors->getCollection()->modelKeys();
        $pairs = DoctorBranch::query()->whereIn('doctor_id', $doctorIds)->whereIn('branch_id', $branchIds)->with('branch')
            ->orderBy('doctor_id')->orderBy('branch_id')->get()->groupBy('doctor_id');
        $assistantCounts = DoctorAssistantAssignment::query()->whereIn('doctor_id', $doctorIds)->whereIn('branch_id', $branchIds)
            ->where('status', AssignmentStatus::Active)
            ->selectRaw('doctor_id, COUNT(DISTINCT assistant_user_id) AS total')->groupBy('doctor_id')->pluck('total', 'doctor_id');

        foreach ($doctors->getCollection() as $doctor) {
            $doctor->setRelation('branchPairs', $pairs->get($doctor->id, new Collection));
            $doctor->setAttribute('assistants_count', (int) ($assistantCounts[$doctor->id] ?? 0));
        }
    }
}
