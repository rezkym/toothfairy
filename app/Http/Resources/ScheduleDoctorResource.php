<?php

namespace App\Http\Resources;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class ScheduleDoctorResource extends JsonResource
{
    /**
     * @param  Collection<int, DoctorBranch>  $practices
     * @param  int|null  $lateToleranceLimit  batas dari `LateToleranceLimit`, dihitung sekali untuk seluruh daftar dokter [D-648]
     */
    public function __construct(private readonly Collection $practices, private readonly ?int $lateToleranceLimit)
    {
        parent::__construct($practices->firstOrFail()->doctor);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $doctor = $this->practices->firstOrFail()->doctor;
        $lastChange = $doctor->lateToleranceLastChange;

        return [
            'id' => $doctor->id, 'display_name' => $doctor->display_name,
            'branches' => ScheduleBranchResource::collection($this->practices->pluck('branch'))->resolve($request),
            'late_after_minutes' => $doctor->late_after_minutes,
            'late_tolerance_limit_minutes' => $this->lateToleranceLimit,
            // D-244 P5, P6: toleransi berlaku di semua cabang dokter; hanya penanda, tanpa nama atau ID cabang lain.
            'late_tolerance_applies_to_other_branches' => $this->appliesToOtherBranches($doctor),
            'late_tolerance_last_change' => $lastChange === null ? null : [
                'causer_name' => $lastChange->causer instanceof User ? $lastChange->causer->name : null,
                'changed_at' => $lastChange->created_at?->toISOString(),
            ],
        ];
    }

    /** Dokter punya praktik aktif di luar cabang yang dapat dioperasikan pengguna; relasi `branches` dimuat controller hanya yang aktif (pasangan + cabang). */
    private function appliesToOtherBranches(Doctor $doctor): bool
    {
        $shown = $this->practices->pluck('branch_id');

        return $doctor->branches->contains(fn (Branch $branch): bool => ! $shown->contains($branch->id));
    }
}
