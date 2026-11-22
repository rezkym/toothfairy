<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use App\Models\DoctorBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris dokter untuk Admin cabang [D-242 butir 3b, D-244 P6]: hanya cabang milik Admin (pasangan aktif maupun nonaktif) dengan
 * `practice_active`, jumlah asisten hanya di cabang Admin, tanpa nama atau ID cabang lain. Pemanggil (`ListDoctors`) mengisi
 * relasi `branchPairs` (dengan `branch` dimuat) dan atribut `assistants_count` pada tiap dokter.
 *
 * @mixin Doctor
 */
class BranchAdminDoctorResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user->name,
            'display_name' => $this->display_name,
            'branches' => $this->resource->getRelation('branchPairs')->map(fn (DoctorBranch $pair): array => [
                'id' => $pair->branch_id, 'name' => $pair->branch->name, 'practice_active' => $pair->is_active,
            ])->values()->all(),
            'late_after_minutes' => $this->late_after_minutes,
            'assistants_count' => (int) $this->resource->getAttribute('assistants_count'),
            'is_active' => $this->is_active,
        ];
    }
}
