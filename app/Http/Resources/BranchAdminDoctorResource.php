<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use App\Models\DoctorBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Baris dokter untuk Admin cabang [D-242 butir 3b, D-244 P6]: hanya cabang milik Admin (pasangan aktif maupun nonaktif) dengan
 * `practice_active`, jumlah asisten hanya di cabang Admin, tanpa nama atau ID cabang lain.
 *
 * @mixin Doctor
 */
class BranchAdminDoctorResource extends JsonResource
{
    /** @param Collection<int, DoctorBranch> $pairs Pasangan dokter ini di cabang Admin (dengan `branch` dimuat). */
    public function __construct(Doctor $doctor, private readonly Collection $pairs, private readonly int $assistantsCount)
    {
        parent::__construct($doctor);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user->name,
            'display_name' => $this->display_name,
            'branches' => $this->pairs->map(fn (DoctorBranch $pair): array => [
                'id' => $pair->branch_id, 'name' => $pair->branch->name, 'practice_active' => $pair->is_active,
            ])->values()->all(),
            'late_after_minutes' => $this->late_after_minutes,
            'assistants_count' => $this->assistantsCount,
            'is_active' => $this->is_active,
        ];
    }
}
