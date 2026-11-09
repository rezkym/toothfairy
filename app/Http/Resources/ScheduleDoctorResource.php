<?php

namespace App\Http\Resources;

use App\Models\DoctorBranch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class ScheduleDoctorResource extends JsonResource
{
    /** @param Collection<int, DoctorBranch> $practices */
    public function __construct(private readonly Collection $practices)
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
        ];
    }
}
