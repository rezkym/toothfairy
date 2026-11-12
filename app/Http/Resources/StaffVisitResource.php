<?php

namespace App\Http\Resources;

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Visit */
class StaffVisitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'patient_name' => $this->patient->name,
            'medical_record_number' => $this->patient->medical_record_number,
            'doctor_name' => $this->doctor->display_name, 'branch_name' => $this->branch->name,
            'branch_timezone' => $this->branch->timezone, 'started_at' => $this->started_at->toISOString(),
        ];
    }
}
