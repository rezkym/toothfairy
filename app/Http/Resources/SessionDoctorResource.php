<?php

namespace App\Http\Resources;

use App\Models\DoctorBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class SessionDoctorResource extends JsonResource
{
    /**
     * @param  Collection<int, DoctorBranch>  $practices
     * @param  bool  $withLateTolerance  halaman Sesi membawa toleransi dokter agar form Buat sesi manual tahu isian toleransi perlu muncul [D-648]
     */
    public function __construct(private readonly Collection $practices, private readonly bool $withLateTolerance = false)
    {
        parent::__construct($practices->firstOrFail()->doctor);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $doctor = $this->practices->firstOrFail()->doctor;

        return [
            'id' => $doctor->id, 'display_name' => $doctor->display_name,
            'branches' => ScheduleBranchResource::collection($this->practices->pluck('branch'))->resolve($request),
        ] + ($this->withLateTolerance ? ['late_after_minutes' => $doctor->late_after_minutes] : []);
    }
}
