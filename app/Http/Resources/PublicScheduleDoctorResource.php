<?php

namespace App\Http\Resources;

use App\Models\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicScheduleDoctorResource extends JsonResource
{
    public function __construct(private readonly Doctor $doctor, private readonly int $remainingCapacity)
    {
        parent::__construct($doctor);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->doctor->id, 'display_name' => $this->doctor->display_name, 'remaining_capacity' => $this->remainingCapacity];
    }
}
